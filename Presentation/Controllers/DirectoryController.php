<?php

namespace App\Services\Cartable\Presentation\Controllers;

use App\Services\Cartable\Application\DirectoryService;
use App\Services\Cartable\Presentation\Requests\DirectoryRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** دسته‌ها، مراحل دسته و سازمان‌های شعبه */
class DirectoryController extends CartableController
{
    public function __construct(private readonly DirectoryService $directory) {}

    // ---------------------------------------------------------------- دسته‌ها

    public function categories(Request $request): JsonResponse
    {
        return $this->guard(function () use ($request) {
            [$start, $length] = $this->window($request);

            return $this->page($this->directory->categories($this->actor($request), $start, $length), fn ($rows) => $this->itemList($rows));
        });
    }

    public function categoryMiniList(Request $request): JsonResponse
    {
        return $this->guard(fn () => $this->items($this->directory->categoryMiniList($this->actor($request))->toArray()));
    }

    public function showCategory(Request $request, int $id): JsonResponse
    {
        return $this->guard(fn () => $this->payload($this->item($this->directory->category($this->actor($request), $id))));
    }

    public function storeCategory(DirectoryRequest $request): JsonResponse
    {
        return $this->guard(fn () => $this->payload($this->item($this->directory->createCategory($this->actor($request), $request->validated())), 'cartable.saved', 201));
    }

    public function updateCategory(DirectoryRequest $request, int $id): JsonResponse
    {
        return $this->guard(fn () => $this->payload($this->item($this->directory->updateCategory($this->actor($request), $id, $request->validated())), 'cartable.saved'));
    }

    public function destroyCategory(Request $request, int $id): JsonResponse
    {
        return $this->guard(fn () => $this->payload($this->item($this->directory->deleteCategory($this->actor($request), $id)), 'cartable.deleted'));
    }

    // ---------------------------------------------------------------- مراحل دسته

    public function categorySteps(Request $request): JsonResponse
    {
        return $this->guard(function () use ($request) {
            [$start, $length] = $this->window($request);
            $categoryId = $request->query('category_id');

            return $this->page(
                $this->directory->categorySteps($this->actor($request), is_numeric($categoryId) ? (int) $categoryId : null, $start, $length),
                fn ($rows) => $this->itemList($rows),
            );
        });
    }

    public function showCategoryStep(Request $request, int $id): JsonResponse
    {
        return $this->guard(fn () => $this->payload($this->item($this->directory->categoryStep($this->actor($request), $id))));
    }

    public function storeCategoryStep(DirectoryRequest $request): JsonResponse
    {
        return $this->guard(fn () => $this->payload($this->item($this->directory->createCategoryStep($this->actor($request), $request->validated())), 'cartable.saved', 201));
    }

    public function updateCategoryStep(DirectoryRequest $request, int $id): JsonResponse
    {
        return $this->guard(fn () => $this->payload($this->item($this->directory->updateCategoryStep($this->actor($request), $id, $request->validated())), 'cartable.saved'));
    }

    public function destroyCategoryStep(Request $request, int $id): JsonResponse
    {
        return $this->guard(fn () => $this->payload($this->item($this->directory->deleteCategoryStep($this->actor($request), $id)), 'cartable.deleted'));
    }

    // ---------------------------------------------------------------- سازمان‌ها

    public function organizations(Request $request): JsonResponse
    {
        return $this->guard(function () use ($request) {
            [$start, $length] = $this->window($request);

            return $this->page($this->directory->organizations($this->actor($request), $start, $length), fn ($rows) => $this->itemList($rows));
        });
    }

    public function organizationMiniList(Request $request): JsonResponse
    {
        return $this->guard(fn () => $this->items($this->directory->organizationMiniList($this->actor($request))->toArray()));
    }

    public function showOrganization(Request $request, int $id): JsonResponse
    {
        return $this->guard(fn () => $this->payload($this->item($this->directory->organization($this->actor($request), $id))));
    }

    public function storeOrganization(DirectoryRequest $request): JsonResponse
    {
        return $this->guard(fn () => $this->payload($this->item($this->directory->createOrganization($this->actor($request), $request->validated())), 'cartable.saved', 201));
    }

    public function updateOrganization(DirectoryRequest $request, int $id): JsonResponse
    {
        return $this->guard(fn () => $this->payload($this->item($this->directory->updateOrganization($this->actor($request), $id, $request->validated())), 'cartable.saved'));
    }

    public function destroyOrganization(Request $request, int $id): JsonResponse
    {
        return $this->guard(fn () => $this->payload($this->item($this->directory->deleteOrganization($this->actor($request), $id)), 'cartable.deleted'));
    }
}
