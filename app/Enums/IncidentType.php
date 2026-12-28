<?php

namespace App\Enums;

/** What the admin sees as going wrong. The words are in lang/fr/admin.php. */
enum IncidentType: string
{
    case Message = 'message';
    case Connection = 'connection';
    case Order = 'order';
    case DeliveryStatus = 'delivery_status';
    case Parcel = 'parcel';

    public function label(): string
    {
        return __("admin.errors.types.{$this->value}");
    }

    public function icon(): string
    {
        return ['message' => 'message', 'connection' => 'alert', 'order' => 'inbox', 'delivery_status' => 'truck', 'parcel' => 'box'][$this->value];
    }
}
