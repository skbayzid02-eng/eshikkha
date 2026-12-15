<?php

namespace App\Models\Concerns;

trait HasAttachment
{
    public function getAttachmentUrlAttribute(): ?string
    {
        if (! $this->attachment_path) {
            return null;
        }

        return asset('storage/'.$this->attachment_path);
    }

    public function getAttachmentTypeAttribute(): ?string
    {
        if (! $this->attachment_path) {
            return null;
        }

        $extension = strtolower(pathinfo($this->attachment_path, PATHINFO_EXTENSION));

        if (in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp'], true)) {
            return 'image';
        }

        if (in_array($extension, ['mp4', 'mov', 'webm', 'avi', 'mkv', '3gp', 'm4v'], true)) {
            return 'video';
        }

        if ($extension === 'pdf') {
            return 'pdf';
        }

        return 'file';
    }
}
