<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['vehicle_id', 'name', 'description', 'status'])]
class Configuration extends Model
{
    use BelongsToWorkspace, SoftDeletes;

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    /** @return HasOne<ConfigurationVersion, $this> */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(ConfigurationVersion::class)->latestOfMany('version_number');
    }

    /** @return HasMany<ConfigurationVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(ConfigurationVersion::class);
    }
}
