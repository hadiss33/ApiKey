<?php

namespace App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Http;

use App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Auth\SepehrCredential;
use App\Services\OTA\Flights\Infrastructure\Providers\Sepehr\V2\Config\SepehrConfig;
use App\Services\OTA\Flights\Domain\Exceptions\ProviderException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * کلاس کلاینت HTTP برای مدیریت و ارسال درخواست‌ها به وب‌سرویس سپهر
 * این کلاس وظیفه برقراری ارتباط با API، اعمال اطلاعات احراز هویت و مدیریت خطاهای شبکه را بر عهده دارد.
 */
class SepehrHttpClient
{
    /**
     * ارسال یک درخواست POST استاندارد به وب‌سرویس سپهر
     *
     * @param SepehrCredential $credential اطلاعات احراز هویت و آدرس پایه تامین‌کننده
     * @param string $method نام متد یا اکشن مورد نظر (مثلا 'Lock')
     * @param array $data داده‌های ارسالی در بدنه درخواست
     * @return array پاسخ دریافتی از API به صورت آرایه
     * @throws ProviderException در صورت بروز هرگونه خطای شبکه یا وب‌سرویس
     */
    public function post(SepehrCredential $credential, string $method, array $data = []): array
    {
        // دریافت آدرس endpoint مربوط به متد ارسالی
        $endpoint = SepehrConfig::getEndpoint($method);
        
        // ادغام پارامترهای احراز هویت اجباری با داده‌های درخواستی کاربر
        $params   = array_merge($credential->buildParams($method), $data);

        try {
            // ارسال درخواست POST و تبدیل پاسخ به JSON؛ متد throw در صورت خطا (کدهای 4xx یا 5xx) استثنا پرتاب می‌کند
            return Http::post($credential->url . $endpoint, $params)->throw()->json();
        } catch (Throwable $e) {
            // کپسوله‌سازی خطاها در قالب خطای اختصاصی تامین‌کننده با کد شناسه ۲001
            throw new ProviderException(
                message:      $e->getMessage() . ' : خطایی رخ داده است. لطفا به واحد IT اطلاع دهید.',
                providerCode: '2001-' . $e->getCode(),
                previous:     $e,
            );
        }
    }

    /**
     * ارسال درخواست POST با مهلت زمانی (Timeout) بالا
     * این متد عمدتاً برای عملیات Book (رزرو قطعی) استفاده می‌شود که فرآیند پردازش آن زمان‌بر است.
     *
     * @param SepehrCredential $credential اطلاعات احراز هویت
     * @param string $method نام متد مورد نظر
     * @param array $data داده‌های ارسالی
     * @param int $timeout مقدار مهلت زمانی به ثانیه (پیش‌فرض ۶۰ ثانیه)
     * @return array پاسخ دریافتی از API به صورت آرایه
     * @throws ProviderException در صورت بروز خطا در فرآیند ارتباط
     */
    public function postWithTimeout(SepehrCredential $credential, string $method, array $data = [], int $timeout = 60): array
    {
        // دریافت آدرس endpoint مربوط به متد ارسالی
        $endpoint = SepehrConfig::getEndpoint($method);
        
        // ادغام پارامترهای احراز هویت با داده‌های اصلی درخواست
        $params   = array_merge($credential->buildParams($method), $data);

        try {
            // تعیین زمان انتظار مشخص برای این درخواست و ارسال آن
            return Http::timeout($timeout)->post($credential->url . $endpoint, $params)->json();
        } catch (Throwable $e) {
            // کپسوله‌سازی خطاهای این متد با کد شناسه اختصاصی ۲002
            throw new ProviderException(
                message:      $e->getMessage() . ' : خطایی رخ داده است.',
                providerCode: '2002-' . $e->getCode(),
                previous:     $e,
            );
        }
    }

    /**
     * ارسال یک درخواست GET به وب‌سرویس سپهر
     *
     * @param SepehrCredential $credential اطلاعات احراز هویت
     * @param string $method نام متد مورد نظر
     * @param array $data پارامترهای ارسالی به صورت Query String
     * @return array پاسخ دریافتی از API به صورت آرایه
     * @throws ProviderException در صورت بروز هرگونه خطا در فرآیند ارتباط
     */
    public function get(SepehrCredential $credential, string $method, array $data = []): array
    {
        // دریافت آدرس endpoint مربوط به متد ارسالی
        $endpoint = SepehrConfig::getEndpoint($method);
        
        // ادغام پارامترهای احراز هویت با ساختار پارامترهای متد GET
        $params   = array_merge($credential->buildParams($method), $data);

        try {
            // ارسال درخواست GET به همراه پارامترها و تبدیل پاسخ نهایی به آرایه JSON
            return Http::get($credential->url . $endpoint, $params)->throw()->json();
        } catch (Throwable $e) {
            // کپسوله‌سازی خطاهای درخواست متد GET با کد شناسه اختصاصی ۲003
            throw new ProviderException(
                message:      $e->getMessage() . ' : خطایی رخ داده است.',
                providerCode: '2003-' . $e->getCode(),
                previous:     $e,
            );
        }
    }
}