<?php

namespace App\Services\Cartable\Presentation\Controllers;

use App\Http\Controllers\Controller;
use App\Services\Cartable\Domain\Actor;
use App\Services\Cartable\Domain\CartableException;
use App\Services\Cartable\Infrastructure\Models\Letter;
use App\Services\Cartable\Infrastructure\Models\LetterStep;
use App\Services\Cartable\Infrastructure\People;
use App\Services\Cartable\Presentation\Resources\ItemResource;
use App\Services\Cartable\Presentation\Resources\LetterResource;
use App\Services\Cartable\Presentation\Resources\StepResource;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * پایه‌ی کنترلرهای کارتابل: کاربر جاری فقط از attributeهای میدلور (authWithJwt + شعبه‌ی دامنه)،
 * قالب خروجی items | payload | error | empty (+ meta)، و تبدیل خطاها بدون نشت جزئیات.
 */
abstract class CartableController extends Controller
{
    private const MAX_LENGTH = 100;

    /** فقط اپراتور پنل (توکن base/trusted) با شعبه‌ی مشخص */
    protected function actor(Request $request): Actor
    {
        $operator = $request->attributes->get('operator');
        $branch = $request->attributes->get('branch');
        $id = (int) (is_object($operator) ? ($operator->id ?? 0) : 0);

        if (! in_array($request->attributes->get('group'), ['base', 'trusted'], true) || $id <= 0 || ! is_numeric($branch)) {
            throw CartableException::forbidden('cartable.access_denied');
        }

        return new Actor('operator', $id, (int) $branch);
    }

    /** @return array{0: int, 1: int} start و length به سبک airplus/DataTables */
    protected function window(Request $request): array
    {
        $length = min(self::MAX_LENGTH, max(1, (int) $request->query('length', 10)));

        return [max(0, (int) $request->query('start', 0)), $length];
    }

    /** @param  callable(): JsonResponse  $callback */
    protected function guard(callable $callback): JsonResponse
    {
        try {
            return $callback();
        } catch (CartableException $e) {
            return $this->error($e->errorCode, __($e->getMessage()), $e->status);
        } catch (Throwable $e) {
            // به handler لاراول و در نتیجه SystemLog (با کد پیگیری) می‌رسد
            report($e);

            return $this->error(5000, __('cartable.server_error'), 500, app()->environment('local')
                ? ['debug' => ['file' => $e->getFile(), 'line' => $e->getLine(), 'exception' => $e->getMessage()]]
                : []);
        }
    }

    protected function payload(array $payload, ?string $messageKey = null, int $status = 200): JsonResponse
    {
        return response()->json([
            'payload' => $payload,
            'empty' => false,
            'meta' => ['timestamp' => time()] + ($messageKey ? ['message' => __($messageKey)] : []),
        ], $status);
    }

    protected function items(array $items): JsonResponse
    {
        return response()->json(['items' => $items, 'empty' => $items === [], 'meta' => ['timestamp' => time()]]);
    }

    /** @param  callable(iterable): array  $map */
    protected function page(LengthAwarePaginator $page, callable $map): JsonResponse
    {
        $items = $map($page->items());

        return response()->json([
            'items' => $items,
            'empty' => $items === [],
            'meta' => [
                'total' => $page->total(),
                'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'timestamp' => time(),
            ],
        ]);
    }

    /** @param  iterable<Letter>  $letters */
    protected function letters(iterable $letters): array
    {
        $people = People::forLetters($letters);

        return collect($letters)->map(fn (Letter $l) => (new LetterResource($l, $people))->resolve())->values()->all();
    }

    protected function letter(Letter $letter): array
    {
        return $this->letters([$letter])[0];
    }

    /** @param  iterable<LetterStep>  $steps */
    protected function steps(iterable $steps): array
    {
        $people = People::forSteps($steps);

        return collect($steps)->map(fn (LetterStep $s) => (new StepResource($s, $people))->resolve())->values()->all();
    }

    protected function item(object $model): array
    {
        return (new ItemResource($model))->resolve();
    }

    protected function itemList(iterable $models): array
    {
        return collect($models)->map(fn ($m) => $this->item($m))->values()->all();
    }

    protected function error(int $code, string $message, int $status, array $meta = []): JsonResponse
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message], 'meta' => ['timestamp' => time()] + $meta], $status);
    }
}
