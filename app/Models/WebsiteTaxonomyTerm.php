<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class WebsiteTaxonomyTerm extends Model
{
    use Auditable, HasUuids, SoftDeletes;

    protected $fillable = ['type', 'name', 'created_by', 'updated_by'];
}
