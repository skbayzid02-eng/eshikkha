/**
 * Pure-JS ISO/IEC 18004 Byte-Mode QR Code SVG Renderer (EC Level M, Versions 1-6).
 * 100% offline, zero external CDN dependencies, razor-sharp SVG for screen & print.
 */
(function (global) {
    'use strict';

    const SPECS = [
        { version: 1, size: 21, totalDataCodewords: 16, numBlocks: 1, ecPerBlock: 10, alignCenters: [] },
        { version: 2, size: 25, totalDataCodewords: 28, numBlocks: 1, ecPerBlock: 16, alignCenters: [6, 18] },
        { version: 3, size: 29, totalDataCodewords: 44, numBlocks: 1, ecPerBlock: 26, alignCenters: [6, 22] },
        { version: 4, size: 33, totalDataCodewords: 64, numBlocks: 2, ecPerBlock: 18, alignCenters: [6, 26] },
        { version: 5, size: 37, totalDataCodewords: 86, numBlocks: 2, ecPerBlock: 24, alignCenters: [6, 30] },
        { version: 6, size: 41, totalDataCodewords: 108, numBlocks: 4, ecPerBlock: 16, alignCenters: [6, 34] },
    ];

    // ISO/IEC 18004 Format Info for EC Level M (00), Mask 0
    const FORMAT_INFO_M0 = 0x5412;

    const GF_EXP = new Uint8Array(512);
    const GF_LOG = new Uint8Array(256);
    (function initGaloisField() {
        let x = 1;
        for (let i = 0; i < 255; i++) {
            GF_EXP[i] = x;
            GF_LOG[x] = i;
            x <<= 1;
            if (x & 0x100) x ^= 0x11d;
        }
        for (let i = 255; i < 512; i++) {
            GF_EXP[i] = GF_EXP[i - 255];
        }
    })();

    function gfMul(a, b) {
        if (a === 0 || b === 0) return 0;
        return GF_EXP[GF_LOG[a] + GF_LOG[b]];
    }

    function rsCompute(data, ecLen) {
        let gen = [1];
        for (let i = 0; i < ecLen; i++) {
            const next = new Array(gen.length + 1).fill(0);
            const root = GF_EXP[i];
            for (let j = 0; j < gen.length; j++) {
                next[j] ^= gen[j];
                next[j + 1] ^= gfMul(gen[j], root);
            }
            gen = next;
        }

        const res = new Array(ecLen).fill(0);
        for (let d = 0; d < data.length; d++) {
            const factor = data[d] ^ res[0];
            for (let i = 0; i < ecLen - 1; i++) {
                res[i] = res[i + 1];
            }
            res[ecLen - 1] = 0;
            if (factor !== 0) {
                for (let i = 0; i < ecLen; i++) {
                    res[i] ^= gfMul(gen[i + 1], factor);
                }
            }
        }
        return res;
    }

    function utf8Bytes(str) {
        if (typeof TextEncoder !== 'undefined') {
            return Array.from(new TextEncoder().encode(str));
        }
        const bytes = [];
        for (let i = 0; i < str.length; i++) {
            const code = str.charCodeAt(i);
            if (code < 0x80) {
                bytes.push(code);
            } else if (code < 0x800) {
                bytes.push(0xc0 | (code >> 6), 0x80 | (code & 0x3f));
            } else {
                bytes.push(0xe0 | (code >> 12), 0x80 | ((code >> 6) & 0x3f), 0x80 | (code & 0x3f));
            }
        }
        return bytes;
    }

    function encodeMatrix(text) {
        const rawBytes = utf8Bytes(String(text || 'ESHIKKHA'));
        let spec = SPECS[SPECS.length - 1];
        for (let i = 0; i < SPECS.length; i++) {
            if (rawBytes.length + 2 <= SPECS[i].totalDataCodewords) {
                spec = SPECS[i];
                break;
            }
        }

        const maxBytes = spec.totalDataCodewords - 2;
        const payload = rawBytes.length > maxBytes ? rawBytes.slice(0, maxBytes) : rawBytes;

        const bits = [];
        function pushBits(val, count) {
            for (let i = count - 1; i >= 0; i--) {
                bits.push((val >> i) & 1);
            }
        }

        pushBits(0x4, 4); // Byte mode
        pushBits(payload.length, 8);
        for (let i = 0; i < payload.length; i++) {
            pushBits(payload[i], 8);
        }

        const totalDataBits = spec.totalDataCodewords * 8;
        const termLen = Math.min(4, Math.max(0, totalDataBits - bits.length));
        pushBits(0, termLen);
        while (bits.length % 8 !== 0) {
            bits.push(0);
        }

        const dataCodewords = [];
        for (let i = 0; i < bits.length; i += 8) {
            let val = 0;
            for (let j = 0; j < 8; j++) {
                val = (val << 1) | bits[i + j];
            }
            dataCodewords.push(val);
        }

        const padBytes = [0xec, 0x11];
        let padIdx = 0;
        while (dataCodewords.length < spec.totalDataCodewords) {
            dataCodewords.push(padBytes[padIdx % 2]);
            padIdx++;
        }

        const blockSize = Math.floor(spec.totalDataCodewords / spec.numBlocks);
        const dataBlocks = [];
        const ecBlocks = [];
        for (let b = 0; b < spec.numBlocks; b++) {
            const block = dataCodewords.slice(b * blockSize, (b + 1) * blockSize);
            dataBlocks.push(block);
            ecBlocks.push(rsCompute(block, spec.ecPerBlock));
        }

        const finalCodewords = [];
        for (let i = 0; i < blockSize; i++) {
            for (let b = 0; b < dataBlocks.length; b++) {
                finalCodewords.push(dataBlocks[b][i]);
            }
        }
        for (let i = 0; i < spec.ecPerBlock; i++) {
            for (let b = 0; b < ecBlocks.length; b++) {
                finalCodewords.push(ecBlocks[b][i]);
            }
        }

        const n = spec.size;
        const modules = Array.from({ length: n }, () => new Array(n).fill(false));
        const isFunction = Array.from({ length: n }, () => new Array(n).fill(false));

        function setFunc(r, c, dark) {
            if (r < 0 || r >= n || c < 0 || c >= n) return;
            modules[r][c] = dark;
            isFunction[r][c] = true;
        }

        function drawFinder(top, left) {
            for (let dr = -1; dr <= 7; dr++) {
                for (let dc = -1; dc <= 7; dc++) {
                    const r = top + dr;
                    const c = left + dc;
                    if (r < 0 || r >= n || c < 0 || c >= n) continue;
                    const dark =
                        dr >= 0 &&
                        dr <= 6 &&
                        dc >= 0 &&
                        dc <= 6 &&
                        (dr === 0 || dr === 6 || dc === 0 || dc === 6 || (dr >= 2 && dr <= 4 && dc >= 2 && dc <= 4));
                    setFunc(r, c, dark);
                }
            }
        }

        drawFinder(0, 0);
        drawFinder(0, n - 7);
        drawFinder(n - 7, 0);

        for (let i = 8; i < n - 8; i++) {
            setFunc(6, i, i % 2 === 0);
            setFunc(i, 6, i % 2 === 0);
        }

        for (let ai = 0; ai < spec.alignCenters.length; ai++) {
            for (let aj = 0; aj < spec.alignCenters.length; aj++) {
                const r = spec.alignCenters[ai];
                const c = spec.alignCenters[aj];
                if (isFunction[r][c]) continue;
                for (let dr = -2; dr <= 2; dr++) {
                    for (let dc = -2; dc <= 2; dc++) {
                        const dark = Math.abs(dr) === 2 || Math.abs(dc) === 2 || (dr === 0 && dc === 0);
                        setFunc(r + dr, c + dc, dark);
                    }
                }
            }
        }

        setFunc(4 * spec.version + 9, 8, true);
        for (let i = 0; i < 9; i++) {
            if (i !== 6) {
                isFunction[8][i] = true;
                isFunction[i][8] = true;
            }
        }
        for (let i = 0; i < 8; i++) {
            isFunction[8][n - 1 - i] = true;
            isFunction[n - 1 - i][8] = true;
        }

        let bitIndex = 0;
        const totalBits = finalCodewords.length * 8;
        let upward = true;

        for (let right = n - 1; right >= 1; right -= 2) {
            if (right === 6) right = 5;
            for (let vert = 0; vert < n; vert++) {
                const r = upward ? n - 1 - vert : vert;
                for (let j = 0; j < 2; j++) {
                    const c = right - j;
                    if (isFunction[r][c]) continue;
                    let dark = false;
                    if (bitIndex < totalBits) {
                        const byte = finalCodewords[bitIndex >> 3];
                        dark = ((byte >> (7 - (bitIndex & 7))) & 1) === 1;
                        bitIndex++;
                    }
                    if ((r + c) % 2 === 0) dark = !dark;
                    modules[r][c] = dark;
                }
            }
            upward = !upward;
        }

        const fmt = FORMAT_INFO_M0;
        for (let i = 0; i <= 5; i++) {
            modules[8][i] = ((fmt >> (14 - i)) & 1) === 1;
        }
        modules[8][7] = ((fmt >> 8) & 1) === 1;
        modules[8][8] = ((fmt >> 7) & 1) === 1;
        modules[7][8] = ((fmt >> 6) & 1) === 1;
        for (let i = 0; i <= 5; i++) {
            modules[5 - i][8] = ((fmt >> (5 - i)) & 1) === 1;
        }
        for (let i = 0; i < 8; i++) {
            modules[8][n - 1 - i] = ((fmt >> i) & 1) === 1;
        }
        for (let i = 0; i < 7; i++) {
            modules[n - 1 - i][8] = ((fmt >> (14 - i)) & 1) === 1;
        }

        return modules;
    }

    function renderToElement(el, text, size, darkColor, lightColor) {
        const matrix = encodeMatrix(text);
        const n = matrix.length;
        const quiet = 2;
        const viewSize = n + quiet * 2;
        let pathD = '';

        for (let r = 0; r < n; r++) {
            for (let c = 0; c < n; c++) {
                if (matrix[r][c]) {
                    pathD += 'M' + (c + quiet) + ',' + (r + quiet) + 'h1v1h-1z';
                }
            }
        }

        const px = Number(size) || 52;
        el.innerHTML =
            '<svg xmlns="http://www.w3.org/2000/svg" width="' +
            px +
            '" height="' +
            px +
            '" viewBox="0 0 ' +
            viewSize +
            ' ' +
            viewSize +
            '" shape-rendering="crispEdges" style="display:block;">' +
            '<rect width="100%" height="100%" fill="' +
            (lightColor || '#ffffff') +
            '"/>' +
            '<path d="' +
            pathD +
            '" fill="' +
            (darkColor || '#0f172a') +
            '"/>' +
            '</svg>';
    }

    function renderAll(selector) {
        document.querySelectorAll(selector).forEach(function (el) {
            const text = el.dataset.qr || 'ESHIKKHA';
            const size = parseInt(el.dataset.size || '52', 10);
            renderToElement(el, text, size, '#0f172a', '#ffffff');
        });
    }

    global.EShikkhaQr = {
        renderToElement: renderToElement,
        renderAll: renderAll,
    };
})(window);
