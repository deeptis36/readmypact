<?php

namespace App\Services;

use App\Constants\DocumentLimits;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UploadLimits
{
    public function documentType(UploadedFile $file): string
    {
        return match (strtolower($file->getClientOriginalExtension())) {
            'pdf' => 'pdf',
            'doc','docx' => 'word',
            'jpg','jpeg','png','webp' => 'image',
        };
    }

    public function hasImagePlan(int $owner): bool
    {
        $now = now();

        return DB::table('user_subscriptions as s')
            ->join('subscription_master as plan', 'plan.id', '=', 's.subscription_master_id')
            ->where('s.user_id', $owner)
            ->where('plan.document_type', 'image')
            ->where('plan.is_active', true)
            ->whereNull('s.cancelled_at')
            ->where('s.starts_at', '<=', $now)
            ->where('s.expires_at', '>', $now)
            ->exists();
    }

    public function checkPhoto(int $owner, Carbon $createdAt): void
    {
        if ($this->hasImagePlan($owner)) {
            return;
        }

        $start = $createdAt->copy()->setTimezone(DocumentLimits::QUOTA_TIMEZONE)->startOfDay();
        $uploadedToday = DB::table('documents')
            ->where('user_id', $owner)->where('document_type', 'image')
            ->where('created_at', '>=', $start->copy()->utc())
            ->where('created_at', '<', $start->copy()->addDay()->utc())->count();

        if ($uploadedToday >= DocumentLimits::FREE_PHOTOS_PER_DAY) {
            throw ValidationException::withMessages([
                'document' => 'You’ve used today’s free photo upload. Try again after midnight IST or get an image subscription.',
            ]);
        }
    }
}
