<?php

namespace App\Services\Cartable\Presentation\Controllers;

use App\Services\Cartable\Application\LetterService;
use App\Services\Cartable\Presentation\Requests\LetterRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Http\Request;

/** نامه‌ها: لیست (بر اساس تب)، نمایش، ثبت، ویرایش (POST به‌خاطر فایل) و حذف */
class LetterController extends CartableController
{
    public function __construct(private readonly LetterService $letters) {}

    public function index(Request $request): JsonResponse
    {
        return $this->guard(function () use ($request) {
            [$start, $length] = $this->window($request);
            $type = $request->query('type');

            return $this->page(
                $this->letters->list($this->actor($request), is_numeric($type) ? (int) $type : null, $start, $length),
                fn ($rows) => $this->letters($rows),
            );
        });
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return $this->guard(fn () => $this->payload($this->letter($this->letters->show($this->actor($request), $id))));
    }

    public function store(LetterRequest $request): JsonResponse
    {
        return $this->guard(fn () => $this->payload(
            $this->letter($this->letters->create($this->actor($request), $request->validated(), self::uploads($request))),
            'cartable.letter.created',
            201,
        ));
    }

    public function update(LetterRequest $request, int $id): JsonResponse
    {
        return $this->guard(fn () => $this->payload(
            $this->letter($this->letters->update($this->actor($request), $id, $request->validated(), self::uploads($request))),
            'cartable.letter.updated',
        ));
    }

    /** files می‌تواند یک فایل یا آرایه باشد (مثل airplus) */
    private static function uploads(Request $request): array
    {
        return array_values(array_filter(Arr::wrap($request->file('files'))));
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        return $this->guard(fn () => $this->payload(
            $this->letter($this->letters->delete($this->actor($request), $id)),
            'cartable.letter.deleted',
        ));
    }
}
