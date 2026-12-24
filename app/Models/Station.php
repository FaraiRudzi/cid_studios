<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Station extends Model
{
    protected $fillable = ['name', 'code', 'province', 'district_id'];

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function cases(): HasMany
    {
        return $this->hasMany(CaseModel::class);
    }
}
