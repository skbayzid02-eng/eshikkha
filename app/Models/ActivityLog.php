<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'actor_id',
        'actor_name',
        'actor_role',
        'institution_id',
        'category',
        'action',
        'severity',
        'description',
        'subject_type',
        'subject_id',
        'reference_id',
        'changes',
        'old_data',
        'new_data',
        'ip_address',
        'user_agent',
    ];

    protected static function booted(): void
    {
        static::deleting(function (): void {
            throw new \LogicException('Audit log entries are immutable and cannot be deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'old_data' => 'array',
            'new_data' => 'array',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    /**
     * @return array<string, array{label: string, badge: string, icon: string}>
     */
    public static function categoryCatalog(): array
    {
        return [
            'institution' => [
                'label' => 'প্রতিষ্ঠান',
                'badge' => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
                'icon' => 'fa-building-columns',
            ],
            'approval' => [
                'label' => 'অনুমোদন ও যাচাই',
                'badge' => 'bg-amber-500/15 text-amber-300 border-amber-500/30',
                'icon' => 'fa-clipboard-check',
            ],
            'admin' => [
                'label' => 'অ্যাডমিন ও RBAC',
                'badge' => 'bg-sky-500/15 text-sky-300 border-sky-500/30',
                'icon' => 'fa-user-shield',
            ],
            'subscription' => [
                'label' => 'সাবস্ক্রিপশন',
                'badge' => 'bg-violet-500/15 text-violet-300 border-violet-500/30',
                'icon' => 'fa-mobile-screen-button',
            ],
            'finance' => [
                'label' => 'ফাইন্যান্স ও পেমেন্ট',
                'badge' => 'bg-lime-500/15 text-lime-300 border-lime-500/30',
                'icon' => 'fa-sack-dollar',
            ],
            'notice' => [
                'label' => 'কমিউনিকেশন',
                'badge' => 'bg-cyan-500/15 text-cyan-300 border-cyan-500/30',
                'icon' => 'fa-bullhorn',
            ],
            'support' => [
                'label' => 'অভিযোগ ও সাপোর্ট',
                'badge' => 'bg-orange-500/15 text-orange-300 border-orange-500/30',
                'icon' => 'fa-headset',
            ],
            'student' => [
                'label' => 'শিক্ষার্থী',
                'badge' => 'bg-indigo-500/15 text-indigo-300 border-indigo-500/30',
                'icon' => 'fa-user-graduate',
            ],
            'teacher' => [
                'label' => 'শিক্ষক',
                'badge' => 'bg-teal-500/15 text-teal-300 border-teal-500/30',
                'icon' => 'fa-chalkboard-user',
            ],
            'security' => [
                'label' => 'নিরাপত্তা',
                'badge' => 'bg-rose-500/15 text-rose-300 border-rose-500/30',
                'icon' => 'fa-shield-halved',
            ],
            'backup' => [
                'label' => 'ব্যাকআপ ও রিস্টোর',
                'badge' => 'bg-purple-500/15 text-purple-300 border-purple-500/30',
                'icon' => 'fa-database',
            ],
            'system' => [
                'label' => 'সিস্টেম ও অ্যাপ সেটিংস',
                'badge' => 'bg-fuchsia-500/15 text-fuchsia-300 border-fuchsia-500/30',
                'icon' => 'fa-sliders',
            ],
        ];
    }

    public function categoryLabel(): string
    {
        return self::categoryCatalog()[$this->category]['label'] ?? ucfirst($this->category);
    }

    public function categoryBadgeClass(): string
    {
        return self::categoryCatalog()[$this->category]['badge'] ?? 'bg-slate-800 text-slate-300 border-slate-700';
    }

    public function categoryIcon(): string
    {
        return self::categoryCatalog()[$this->category]['icon'] ?? 'fa-clock-rotate-left';
    }

    public function actorRoleLabel(): string
    {
        return match ($this->actor_role) {
            'super_admin' => 'Root Super Admin',
            'platform_admin' => 'Admin Account',
            'super_admin_staff' => 'Super Admin কর্মী',
            'institution_admin' => 'Institution Admin',
            'teacher' => 'শিক্ষক',
            'system' => 'সিস্টেম',
            default => ucfirst(str_replace('_', ' ', (string) ($this->actor_role ?: 'guest'))),
        };
    }
}
