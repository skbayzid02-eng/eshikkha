(function () {
    'use strict';

    const DB_NAME = 'eshikkha_institution_offline_v1';
    const DB_VERSION = 1;
    const STORE_SNAPSHOTS = 'snapshots';
    const STORE_OUTBOX = 'outbox';

    function generateUuid() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }
        return 'mut-' + Date.now() + '-' + Math.random().toString(36).slice(2, 11);
    }

    function openDb() {
        return new Promise((resolve, reject) => {
            if (!('indexedDB' in window)) {
                reject(new Error('IndexedDB unavailable'));
                return;
            }
            const req = indexedDB.open(DB_NAME, DB_VERSION);
            req.onupgradeneeded = (event) => {
                const db = event.target.result;
                if (!db.objectStoreNames.contains(STORE_SNAPSHOTS)) {
                    db.createObjectStore(STORE_SNAPSHOTS, { keyPath: 'key' });
                }
                if (!db.objectStoreNames.contains(STORE_OUTBOX)) {
                    db.createObjectStore(STORE_OUTBOX, { keyPath: 'client_mutation_id' });
                }
            };
            req.onsuccess = () => resolve(req.result);
            req.onerror = () => reject(req.error);
        });
    }

    async function dbPut(storeName, value) {
        const db = await openDb();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(storeName, 'readwrite');
            tx.objectStore(storeName).put(value);
            tx.oncomplete = () => resolve(true);
            tx.onerror = () => reject(tx.error);
        });
    }

    async function dbGet(storeName, key) {
        const db = await openDb();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(storeName, 'readonly');
            const req = tx.objectStore(storeName).get(key);
            req.onsuccess = () => resolve(req.result || null);
            req.onerror = () => reject(req.error);
        });
    }

    async function dbGetAll(storeName) {
        const db = await openDb();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(storeName, 'readonly');
            const req = tx.objectStore(storeName).getAll();
            req.onsuccess = () => resolve(req.result || []);
            req.onerror = () => reject(req.error);
        });
    }

    async function dbDelete(storeName, key) {
        const db = await openDb();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(storeName, 'readwrite');
            tx.objectStore(storeName).delete(key);
            tx.oncomplete = () => resolve(true);
            tx.onerror = () => reject(tx.error);
        });
    }

    function csrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function showToast(message, type) {
        const toast = document.createElement('div');
        const bg = type === 'warning' ? 'bg-amber-600' : type === 'error' ? 'bg-rose-600' : 'bg-emerald-600';
        toast.className = `fixed bottom-5 left-5 z-50 ${bg} text-white px-4 py-3 rounded-xl shadow-xl text-xs font-semibold flex items-center gap-2 max-w-md`;
        toast.textContent = message;
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), 4500);
    }

    function classifyForm(form) {
        const action = (form.getAttribute('action') || '').toLowerCase();
        const method = (form.getAttribute('method') || 'GET').toUpperCase();
        if (method !== 'POST') {
            return null;
        }
        if (action.endsWith('/institution/attendance')) {
            return 'attendance_bulk';
        }
        if (action.includes('/institution/homework-diary/homework') && !action.includes('/status')) {
            return 'homework';
        }
        if (action.includes('/institution/homework-diary/diary')) {
            return 'class_report';
        }
        if (action.endsWith('/institution/notices')) {
            return 'notice';
        }
        return null;
    }

    function formToPayload(form, entityType) {
        const fd = new FormData(form);
        if (entityType === 'attendance_bulk') {
            const date = fd.get('date') || new Date().toISOString().slice(0, 10);
            const records = [];
            for (const [key, value] of fd.entries()) {
                const m = key.match(/^attendance\[(\d+)\]$/);
                if (m) {
                    records.push({
                        student_id: Number(m[1]),
                        date: String(date),
                        status: String(value),
                    });
                }
            }
            return { date: String(date), records };
        }

        const payload = {};
        for (const [key, value] of fd.entries()) {
            if (key === '_token' || key === '_method' || value instanceof File) {
                continue;
            }
            payload[key] = value;
        }
        return payload;
    }

    const state = {
        online: navigator.onLine,
        syncing: false,
        pendingCount: 0,
        conflicts: [],
        lastSyncedAt: null,
        listeners: [],
    };

    function notify() {
        state.listeners.forEach((fn) => {
            try {
                fn({ ...state });
            } catch (_) {}
        });
    }

    async function refreshPendingCount() {
        try {
            const items = await dbGetAll(STORE_OUTBOX);
            state.pendingCount = items.length;
        } catch (_) {
            state.pendingCount = 0;
        }
        notify();
    }

    async function pullBundle() {
        if (!navigator.onLine) {
            return null;
        }
        try {
            const res = await fetch('/institution/offline-sync/bundle', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            if (!res.ok) {
                return null;
            }
            const json = await res.json();
            if (json && json.success && json.data) {
                await dbPut(STORE_SNAPSHOTS, {
                    key: 'institution_bundle',
                    data: json.data,
                    saved_at: new Date().toISOString(),
                });
                state.conflicts = Array.isArray(json.data.open_conflicts) ? json.data.open_conflicts : [];
                state.lastSyncedAt = json.data.server_timestamp || new Date().toISOString();
                notify();
                return json.data;
            }
        } catch (_) {}
        return null;
    }

    async function enqueueMutation(entityType, payload, operation = 'upsert') {
        const snapshot = await dbGet(STORE_SNAPSHOTS, 'institution_bundle');
        const baseVersionAt = snapshot && snapshot.data ? snapshot.data.server_timestamp : null;

        const record = {
            client_mutation_id: generateUuid(),
            entity_type: entityType,
            operation,
            payload,
            base_version_at: baseVersionAt,
            client_updated_at: new Date().toISOString(),
            queued_at: new Date().toISOString(),
        };

        await dbPut(STORE_OUTBOX, record);
        await refreshPendingCount();
        return record;
    }

    async function syncNow() {
        if (state.syncing || !navigator.onLine) {
            return;
        }
        const queued = await dbGetAll(STORE_OUTBOX);
        if (queued.length === 0) {
            await pullBundle();
            return;
        }

        state.syncing = true;
        notify();

        try {
            const res = await fetch('/institution/offline-sync/push', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({ operations: queued }),
            });

            if (res.ok) {
                const json = await res.json();
                const results = (json && json.data && Array.isArray(json.data.results)) ? json.data.results : [];
                let conflictCount = 0;

                for (const item of results) {
                    if (
                        item.status === 'applied' ||
                        item.status === 'duplicate' ||
                        item.status === 'conflict_preserved' ||
                        item.status === 'conflict_merged'
                    ) {
                        await dbDelete(STORE_OUTBOX, item.client_mutation_id);
                    }
                    if (item.status === 'conflict_preserved') {
                        conflictCount++;
                    }
                }

                await refreshPendingCount();
                await pullBundle();

                const isEn = document.documentElement.lang === 'en';
                if (conflictCount > 0) {
                    showToast(
                        isEn
                            ? `Synced with ${conflictCount} conflict(s) preserved safely. Review in Conflicts panel.`
                            : `সিঙ্ক সম্পন্ন হয়েছে, তবে ${conflictCount} টি কনফ্লিক্ট নিরাপদে সংরক্ষিত আছে। কনফ্লিক্ট তালিকা থেকে সমাধান করুন।`,
                        'warning'
                    );
                } else if (results.length > 0) {
                    showToast(
                        isEn
                            ? `Offline changes (${results.length}) synced to server successfully.`
                            : `অফলাইনের ${results.length} টি পরিবর্তন সার্ভারে সফলভাবে সিঙ্ক হয়েছে।`,
                        'success'
                    );
                }
            }
        } catch (_) {
            // Keep items safely in IndexedDB outbox for next retry.
        } finally {
            state.syncing = false;
            notify();
        }
    }

    async function resolveConflict(conflictId, decision) {
        const res = await fetch(`/institution/offline-sync/conflicts/${conflictId}/resolve`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify({ decision }),
        });
        if (res.ok) {
            await pullBundle();
            return true;
        }
        return false;
    }

    function attachOfflineFormInterceptor() {
        document.addEventListener('submit', async (event) => {
            const form = event.target;
            if (!(form instanceof HTMLFormElement)) {
                return;
            }
            const entityType = classifyForm(form);
            if (!entityType) {
                return;
            }

            if (navigator.onLine) {
                return;
            }

            event.preventDefault();
            const payload = formToPayload(form, entityType);
            await enqueueMutation(entityType, payload, 'upsert');

            const isEn = document.documentElement.lang === 'en';
            showToast(
                isEn
                    ? 'Saved offline locally. It will auto-sync as soon as internet returns.'
                    : 'অফলাইনে লোকালভাবে সেভ হয়েছে। ইন্টারনেট ফিরে আসলেই স্বয়ংক্রিয়ভাবে সার্ভারে সিঙ্ক হবে।',
                'warning'
            );
        });
    }

    function registerServiceWorker() {
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('/institution-sw.js', { scope: '/institution' }).catch(() => {});
        }
    }

    window.addEventListener('online', () => {
        state.online = true;
        notify();
        syncNow();
    });

    window.addEventListener('offline', () => {
        state.online = false;
        notify();
    });

    window.EShikkhaOfflineSync = {
        subscribe(fn) {
            state.listeners.push(fn);
            fn({ ...state });
        },
        syncNow,
        pullBundle,
        enqueueMutation,
        resolveConflict,
        getSnapshot: () => dbGet(STORE_SNAPSHOTS, 'institution_bundle'),
    };

    document.addEventListener('DOMContentLoaded', () => {
        registerServiceWorker();
        attachOfflineFormInterceptor();
        refreshPendingCount();
        if (navigator.onLine) {
            syncNow();
        }
        setInterval(() => {
            if (navigator.onLine && state.pendingCount > 0) {
                syncNow();
            }
        }, 30000);
    });
})();
