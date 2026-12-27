<?php

namespace App\Services\Mcp;

use App\Models\Official\Operators\Operator;
use Illuminate\Database\Eloquent\Collection;

class TokenService
{
    public const PREFIX = 'mcp_';

    /** operator_id توکن عمومی شعبه؛ شناسه‌ی هیچ اپراتوری صفر نیست */
    public const PUBLIC_OPERATOR = 0;

    public function __construct(private readonly McpTools $catalog) {}

    /** @return array{0: McpToken, 1: string}|null  null = سقف توکن فعال پر است. متن توکن فقط همین یک بار وجود دارد. */
    public function create(int $tenantId, int $operatorId, string $name, bool $canWrite): ?array
    {
        if ($this->owned($tenantId, $operatorId)->count() >= (int) config('mcp.max_tokens_per_operator')) {
            return null;
        }

        $plain = self::PREFIX . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $days = (int) config('mcp.token_ttl_days');

        $token = McpToken::query()->create([
            'tenant_id' => $tenantId,
            'operator_id' => $operatorId,
            'name' => $name,
            'token_hash' => hash('sha256', $plain),
            'can_write' => $canWrite && $this->catalog->allowWrite(),
            'expires_at' => $days > 0 ? now()->addDays($days) : null,
        ]);

        return [$token, $plain];
    }

    /**
     * ردیف خام اپراتور فعالی که خودش عضو همین شعبه است. استثنایی برای ادمین شعبه‌ی مرکزی وجود ندارد:
     * از راه MCP هیچ‌کس شعبه‌ای را که عضوش نیست نمی‌بیند.
     */
    public function activeMember(int $tenantId, int $operatorId): ?object
    {
        return Operator::query()
            ->whereKey($operatorId)
            ->where('status', 1)
            ->whereHas('branches', fn ($q) => $q->where('branch', $tenantId))
            ->toBase()
            ->first();
    }

    /** توکن‌های فعال خود اپراتور در همان شعبه */
    public function owned(int $tenantId, int $operatorId): Collection
    {
        return McpToken::query()->active()
            ->where('tenant_id', $tenantId)
            ->where('operator_id', $operatorId)
            ->orderByDesc('id')
            ->get();
    }

    public function revoke(int $id, int $tenantId, int $operatorId): bool
    {
        return McpToken::query()->active()
            ->whereKey($id)
            ->where('tenant_id', $tenantId)
            ->where('operator_id', $operatorId)
            ->update(['revoked_at' => now()]) > 0;
    }

    /** هر درخواست دوباره می‌سنجد: توکن فعال، اپراتور فعال و هنوز عضو شعبه */
    public function authenticate(string $plain): ?McpIdentity
    {
        if (! str_starts_with($plain, self::PREFIX)) {
            return null;
        }

        $token = McpToken::query()->active()->where('token_hash', hash('sha256', $plain))->first();

        if (! $token) {
            return null;
        }

        $operator = $token->operator_id === self::PUBLIC_OPERATOR
            ? (object) ['id' => self::PUBLIC_OPERATOR, 'is_admin' => 0, 'access' => null]
            : $this->activeMember($token->tenant_id, $token->operator_id);

        if (! $operator) {
            return null;
        }

        if (! $token->last_used_at || $token->last_used_at->lt(now()->subMinute())) {
            $token->update(['last_used_at' => now()]);
        }

        return new McpIdentity($token->id, $token->tenant_id, $operator, $token->can_write);
    }
}
