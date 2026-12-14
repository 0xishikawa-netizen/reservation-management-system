<?php

declare(strict_types=1);

namespace App\Domain\Integration\Enum;

/**
 * 外部予約サービスごとに対応する機能が異なるため、操作単位で定義する。
 */
enum ProviderCapability: string
{
    case ReadReservations = 'read_reservations';
    case CreateReservations = 'create_reservations';
    case UpdateReservations = 'update_reservations';
    case CancelReservations = 'cancel_reservations';
    case ReadAvailability = 'read_availability';
    case ReadCustomers = 'read_customers';
    case Webhook = 'webhook';
    case Polling = 'polling';
}
