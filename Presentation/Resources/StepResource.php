<?php

namespace App\Services\Cartable\Presentation\Resources;

use App\Services\Cartable\Infrastructure\Models\LetterStep;
use App\Services\Cartable\Infrastructure\People;
use Illuminate\Http\Resources\Json\JsonResource;

/** یک مرحله‌ی نامه؛ approved_by و receiver به‌صورت شیء (مثل خروجی پروکسی قبلی) */
class StepResource extends JsonResource
{
    public function __construct(LetterStep $step, private readonly People $people)
    {
        parent::__construct($step);
    }

    public function toArray($request): array
    {
        /** @var LetterStep $step */
        $step = $this->resource;
        [$type, $id] = $step->receiver();

        return [
            'id' => $step->id,
            'letter_id' => $step->letter_id,
            'letter_subject' => $step->relationLoaded('letter') ? $step->letter?->subject : null,
            'letter_status' => $step->relationLoaded('letter') ? $step->letter?->status : null,
            'category_step_id' => $step->category_step_id,
            'category_step_title' => $step->categoryStep?->title_step,
            'step' => $step->step,
            'description' => $step->description,
            'manual' => $step->manual,
            'receiver_type' => $type,
            'receiver' => $this->people->receiver($type, $id),
            'approved_by' => $this->people->operator($step->approved_by),
            'approved_at' => $step->approved_at,
            'status' => $step->status,
            'created_at' => $step->created_at,
            'updated_at' => $step->updated_at,
        ];
    }
}
