<?php

namespace App\Services\Cartable\Application;

use App\Models\Official\Operators\Operator;
use App\Services\Cartable\Domain\Actor;
use App\Services\Cartable\Domain\CartableException;
use App\Services\Cartable\Infrastructure\Models\Category;
use App\Services\Cartable\Infrastructure\Models\CategoryStep;
use App\Services\Cartable\Infrastructure\Models\Organization;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** تعریف‌های پایه‌ی کارتابل در شعبه‌ی کاربر: دسته‌ها، مراحل دسته و سازمان‌ها */
class DirectoryService
{
    public static function paginate(Builder $query, int $start, int $length): LengthAwarePaginator
    {
        return $query->paginate($length, ['*'], 'page', intdiv($start, $length) + 1);
    }

    // ---------------------------------------------------------------- دسته‌ها

    public function categories(Actor $actor, int $start, int $length): LengthAwarePaginator
    {
        return self::paginate(Category::query()->where('branch', $actor->branch)->orderByDesc('id'), $start, $length);
    }

    public function categoryMiniList(Actor $actor): Collection
    {
        return Category::query()->where('branch', $actor->branch)->orderBy('title')->get(['id', 'title', 'is_executable']);
    }

    public function category(Actor $actor, int $id): Category
    {
        return Category::query()->where('branch', $actor->branch)->find($id)
            ?? throw CartableException::notFound('cartable.category.not_found');
    }

    public function createCategory(Actor $actor, array $data): Category
    {
        return Category::create([
            'branch' => $actor->branch,
            'operator_id' => $actor->id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'is_executable' => (bool) ($data['is_executable'] ?? false),
        ]);
    }

    public function updateCategory(Actor $actor, int $id, array $data): Category
    {
        $category = $this->category($actor, $id);

        if (($data['is_executable'] ?? false) && ! $category->is_executable && $category->steps()->exists()) {
            throw CartableException::invalid('cartable.category.has_steps');
        }

        $category->update(array_intersect_key($data, array_flip(['title', 'description', 'is_executable'])));

        return $category;
    }

    public function deleteCategory(Actor $actor, int $id): Category
    {
        $category = $this->category($actor, $id);
        $category->delete();

        return $category;
    }

    // ---------------------------------------------------------------- مراحل دسته

    public function categorySteps(Actor $actor, ?int $categoryId, int $start, int $length): LengthAwarePaginator
    {
        $query = CategoryStep::query()
            ->with('category')
            ->whereHas('category', fn (Builder $c) => $c->where('branch', $actor->branch))
            ->when($categoryId, fn (Builder $q) => $q->where('category_id', $categoryId))
            ->orderBy('category_id')
            ->orderBy('order');

        return self::paginate($query, $start, $length);
    }

    public function categoryStep(Actor $actor, int $id): CategoryStep
    {
        return CategoryStep::query()
            ->with('category')
            ->whereHas('category', fn (Builder $c) => $c->where('branch', $actor->branch))
            ->find($id)
            ?? throw CartableException::notFound('cartable.category_step.not_found');
    }

    public function createCategoryStep(Actor $actor, array $data): CategoryStep
    {
        $category = $this->category($actor, (int) $data['category_id']);

        if ($category->is_executable) {
            throw CartableException::invalid('cartable.category.executable_no_steps');
        }

        $this->assertReceiver($actor, $data['receiver_type'], (int) $data['receiver_id']);

        $step = $category->steps()->create([
            'title_step' => $data['title_step'],
            'order' => $data['order'] ?? ((int) $category->steps()->max('order') + 1),
            'receiver_type' => $data['receiver_type'],
            'receiver_id' => (int) $data['receiver_id'],
        ]);

        return $step->setRelation('category', $category);
    }

    public function updateCategoryStep(Actor $actor, int $id, array $data): CategoryStep
    {
        $step = $this->categoryStep($actor, $id);

        if (isset($data['category_id']) && (int) $data['category_id'] !== $step->category_id) {
            $target = $this->category($actor, (int) $data['category_id']);
            if ($target->is_executable) {
                throw CartableException::invalid('cartable.category.executable_no_steps');
            }
            $step->setRelation('category', $target);
        }

        $type = $data['receiver_type'] ?? $step->receiver_type;
        $receiver = (int) ($data['receiver_id'] ?? $step->receiver_id);
        if (isset($data['receiver_type']) || isset($data['receiver_id'])) {
            $this->assertReceiver($actor, $type, $receiver);
        }

        $step->update(array_intersect_key($data, array_flip(['title_step', 'order', 'category_id', 'receiver_type', 'receiver_id'])));

        return $step;
    }

    public function deleteCategoryStep(Actor $actor, int $id): CategoryStep
    {
        $step = $this->categoryStep($actor, $id);
        $step->delete();

        return $step;
    }

    // ---------------------------------------------------------------- سازمان‌ها

    public function organizations(Actor $actor, int $start, int $length): LengthAwarePaginator
    {
        return self::paginate(Organization::query()->where('branch', $actor->branch)->orderByDesc('id'), $start, $length);
    }

    public function organizationMiniList(Actor $actor): Collection
    {
        return Organization::query()->where('branch', $actor->branch)->where('status', true)->orderBy('title')->get(['id', 'title']);
    }

    public function organization(Actor $actor, int $id): Organization
    {
        return Organization::query()->where('branch', $actor->branch)->find($id)
            ?? throw CartableException::notFound('cartable.organization.not_found');
    }

    public function createOrganization(Actor $actor, array $data): Organization
    {
        return Organization::create([
            'branch' => $actor->branch,
            'operator_id' => $actor->id,
            'status' => $data['status'] ?? true,
        ] + array_intersect_key($data, array_flip(['title', 'email', 'phone', 'address', 'website'])));
    }

    public function updateOrganization(Actor $actor, int $id, array $data): Organization
    {
        $organization = $this->organization($actor, $id);
        $organization->update(array_intersect_key($data, array_flip(['title', 'email', 'phone', 'address', 'website', 'status'])));

        return $organization;
    }

    public function deleteOrganization(Actor $actor, int $id): Organization
    {
        $organization = $this->organization($actor, $id);
        $organization->delete();

        return $organization;
    }

    // ---------------------------------------------------------------- کمکی

    /** گیرنده باید واقعاً وجود داشته باشد: اپراتور فعال، یا سازمانی در همین شعبه (همکار بدون بررسی) */
    public function assertReceiver(Actor $actor, string $type, int $id): void
    {
        $exists = match ($type) {
            'operator' => Operator::query()->whereKey($id)->where('status', 1)->exists(),
            'organization' => Organization::query()->where('branch', $actor->branch)->whereKey($id)->exists(),
            default => true,
        };

        if (! $exists) {
            throw CartableException::invalid('cartable.receiver.not_found');
        }
    }
}
