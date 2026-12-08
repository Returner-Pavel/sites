<?php

namespace Sites\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Pterodactyl\Models\User;

/**
 * @property int $id
 * @property string $uuid
 * @property string $domain
 * @property list<string> $aliases
 * @property int $user_id
 * @property string $status
 * @property string $ssl
 * @property string|null $system_user
 * @property int $disk_bytes
 * @property string|null $last_error
 * @property User $user
 */
class Site extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_ERROR = 'error';
    public const STATUS_SUSPENDED = 'suspended';

    protected $table = 'ext_sites_sites';

    protected $fillable = ['domain', 'aliases', 'user_id'];

    protected $attributes = ['aliases' => '[]', 'status' => self::STATUS_PENDING, 'ssl' => 'none'];

    protected function casts(): array
    {
        return ['aliases' => 'array', 'disk_bytes' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(fn (Site $site) => $site->uuid ??= (string) Str::uuid());
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isAccessibleBy(User $user): bool
    {
        return $user->root_admin || $this->user_id === $user->id;
    }

    /** Данные хелпера (info/provision/ssl) -> поля модели. */
    public function fillFromHelper(array $info): void
    {
        $this->system_user = $info['user'] ?? $this->system_user;
        $this->ssl = $info['ssl'] ?? $this->ssl;
        if (($info['ssl_supported'] ?? true) === false && $this->ssl === 'none') {
            $this->ssl = 'unavailable';
        }
        $this->disk_bytes = (int) ($info['disk_bytes'] ?? $this->disk_bytes);
        if (isset($info['suspended'])) {
            $this->status = $info['suspended'] ? self::STATUS_SUSPENDED : self::STATUS_ACTIVE;
        }
    }

    public function toApi(bool $admin = false): array
    {
        $data = [
            'uuid' => $this->uuid,
            'domain' => $this->domain,
            'aliases' => $this->aliases,
            'status' => $this->status,
            'ssl' => $this->ssl,
            'disk_bytes' => $this->disk_bytes,
            'last_error' => $this->last_error,
            'sftp_username' => $this->system_user,
            'created_at' => $this->created_at?->toAtomString(),
        ];
        if ($admin) {
            $data['owner'] = ['id' => $this->user_id, 'username' => $this->user?->username, 'email' => $this->user?->email];
        }

        return $data;
    }
}
