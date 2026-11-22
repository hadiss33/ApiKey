<?php

namespace App\Services\Cartable\Presentation\Resources;

use App\Services\Cartable\Application\LetterService;
use App\Services\Cartable\Infrastructure\Models\Letter;
use App\Services\Cartable\Infrastructure\People;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * خروجی نامه با همان کلیدهای پروکسی قبلی (requester/operator/receiver/approved_by به‌صورت شیء اپراتور، branch = اطلاعات شعبه)
 * تا فرانت بدون تغییر کار کند. همه‌ی داده‌ها از رابطه‌های از پیش بارگذاری‌شده و People می‌آید، بدون کوئری اضافه.
 */
class LetterResource extends JsonResource
{
    public function __construct(Letter $letter, private readonly People $people)
    {
        parent::__construct($letter);
    }

    public function toArray($request): array
    {
        /** @var Letter $letter */
        $letter = $this->resource;
        $current = $letter->currentStep;
        [$currentType, $currentId] = $current ? $current->receiver() : [null, null];

        return [
            'id' => $letter->id,
            'subject' => $letter->subject,
            'body' => $letter->body,
            'requester' => $this->people->operator($letter->requester_id),
            'category' => [
                'id' => $letter->category?->id,
                'title' => $letter->category?->title,
                'is_executable' => (bool) $letter->category?->is_executable,
            ],
            'origin' => $letter->origin?->toApi(),
            'destination' => $letter->destination_url ?? $letter->destination?->toApi(),
            'branch' => $this->people->office($letter->branch),
            'status' => $letter->status,
            'current_step_id' => $letter->current_step_id,
            // مسئول مرحله‌ی جاری (در airplus همیشه null برمی‌گشت)
            'operator' => $currentType === 'operator' ? $this->people->operator($currentId) : $this->people->receiver($currentType, $currentId),
            'steps' => $letter->steps->map(fn ($step) => (new StepResource($step->setRelation('letter', $letter), $this->people))->resolve())->all(),
            'ccs' => $letter->ccs->map(fn ($cc) => [
                'id' => $cc->id,
                'title' => $cc->title,
                'receiver_type' => $cc->receiver_type,
                'receiver' => $this->people->receiver($cc->receiver_type, $cc->receiver_id),
                'type' => $cc->type,
                'seen_at' => $cc->seen_at,
            ])->all(),
            'files' => $letter->attachments->map(fn ($media) => [
                'id' => $media->id,
                'name' => $media->name,
                'extension' => $media->extension,
                'size' => $media->size,
                'url' => Storage::disk(LetterService::DISK)->url($media->path),
                'created_at' => $media->created_at,
            ])->all(),
            'feedback' => $letter->feedback?->score,
            'created_at' => $letter->created_at,
            'updated_at' => $letter->updated_at,
        ];
    }
}
