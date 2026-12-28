<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Who did what in the admin area. Only added to, never changed. */
class AdminAction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['admin_id', 'seller_id', 'incident_id', 'action'];

    /** Call it in the transaction of the action itself. */
    public static function record(string $action, int $sellerId, ?int $incidentId = null): void
    {
        self::create(['admin_id' => Auth::guard('admin')->id(), 'seller_id' => $sellerId, 'incident_id' => $incidentId, 'action' => $action]);
    }
}
