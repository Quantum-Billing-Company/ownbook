<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A checked request from another Ownbook site to join or leave the Ownbook Reader list.
 * Kept only on the directory hub (see App\Support\Directory).
 */
class DirectoryRequest extends Model
{
    protected $fillable = ['site_url', 'feed_url', 'action', 'title', 'description', 'version'];
}
