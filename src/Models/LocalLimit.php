<?php

namespace Sites\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $server_id
 * @property int $local_limit
 */
class LocalLimit extends Model
{
    protected $table = 'ext_sites_local_limits';

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['local_limit' => 'integer'];
    }
}
