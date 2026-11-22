<?php

namespace App\Services\Cartable\Domain;

/** قوانین خالص گردش نامه: وضعیت‌ها، نگاشت تب‌های فرانت، و این‌که چه کسی مسئول یک مرحله است. */
final class Workflow
{
    /** وضعیت نامه و مرحله: در جریان (برای مرحله: فعال/در انتظار) */
    public const ACTIVE = 1;

    public const REJECTED = 2;

    public const DONE = 3;

    public const APPROVE = 1;

    public const REJECT = 2;

    public const RECEIVER_TYPES = ['operator', 'colleague', 'organization'];

    /** تب‌های فرانت (type=4/5/6) ← وضعیت نامه؛ هر مقدار دیگر = در جریان */
    public static function statusForListType(?int $type): int
    {
        return match ($type) {
            5 => self::REJECTED,
            6 => self::DONE,
            default => self::ACTIVE,
        };
    }

    /**
     * آیا این کاربر مسئول مرحله است؟ مرحله‌ی دستی: approved_by (اپراتور).
     * مرحله‌ی خودکار: گیرنده‌ی مرحله‌ی دسته؛ گیرنده‌ی سازمانی را اپراتور سازنده‌ی آن سازمان پردازش می‌کند.
     */
    public static function isResponsible(Actor $actor, ?string $receiverType, ?int $receiverId, ?int $organizationOwnerId = null): bool
    {
        if ($receiverType === null || $receiverId === null) {
            return false;
        }

        if ($receiverType === 'organization') {
            return $actor->type === 'operator' && $organizationOwnerId === $actor->id;
        }

        return $receiverType === $actor->type && $receiverId === $actor->id;
    }

    /** بازگشت فقط به عقب (یا همان مرحله وقتی رد شده) مجاز است */
    public static function canReturnTo(int $targetStep, int $currentStep, int $letterStatus): bool
    {
        return $letterStatus !== self::DONE && $targetStep <= $currentStep;
    }
}
