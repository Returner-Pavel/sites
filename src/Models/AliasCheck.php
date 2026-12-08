<?php

namespace Sites\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $allocation_id
 * @property string $alias
 * @property string $source
 * @property list<string>|null $resolved_ips
 * @property \Illuminate\Support\Carbon $verified_at
 */
class AliasCheck extends Model
{
    protected $table = 'ext_sites_alias_checks';

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['resolved_ips' => 'array', 'verified_at' => 'datetime'];
    }
}
