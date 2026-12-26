<?php

namespace App\Services;

final class StockAvailabilityCheckResult
{
    public const REQUEST_TYPE_ISSUE = 'issue';

    public const REQUEST_TYPE_TRANSFER = 'transfer';

    public const REQUEST_TYPE_RESERVATION = 'reservation';

    public const REQUEST_TYPES = [
        self::REQUEST_TYPE_ISSUE,
        self::REQUEST_TYPE_TRANSFER,
        self::REQUEST_TYPE_RESERVATION,
    ];

    public const REQUEST_TYPE_LABELS = [
        self::REQUEST_TYPE_ISSUE => 'Issue',
        self::REQUEST_TYPE_TRANSFER => 'Transfer',
        self::REQUEST_TYPE_RESERVATION => 'Reservation',
    ];

    private function __construct(
        public readonly bool $isAllowed,
        public readonly string $requestType,
        public readonly int $productId,
        public readonly int $warehouseId,
        public readonly float $onHand,
        public readonly float $reserved,
        public readonly float $allocated,
        public readonly float $available,
        public readonly float $requestedQuantity,
        public readonly float $shortfall,
        public readonly string $message,
    ) {}

    public static function allowed(
        string $requestType,
        int $productId,
        int $warehouseId,
        float $onHand,
        float $reserved,
        float $allocated,
        float $available,
        float $requestedQuantity,
        string $message,
    ): self {
        return new self(
            isAllowed: true,
            requestType: $requestType,
            productId: $productId,
            warehouseId: $warehouseId,
            onHand: $onHand,
            reserved: $reserved,
            allocated: $allocated,
            available: $available,
            requestedQuantity: $requestedQuantity,
            shortfall: 0.0,
            message: $message,
        );
    }

    public static function rejected(
        string $requestType,
        int $productId,
        int $warehouseId,
        float $onHand,
        float $reserved,
        float $allocated,
        float $available,
        float $requestedQuantity,
        float $shortfall,
        string $message,
    ): self {
        return new self(
            isAllowed: false,
            requestType: $requestType,
            productId: $productId,
            warehouseId: $warehouseId,
            onHand: $onHand,
            reserved: $reserved,
            allocated: $allocated,
            available: $available,
            requestedQuantity: $requestedQuantity,
            shortfall: $shortfall,
            message: $message,
        );
    }

    public function isRejected(): bool
    {
        return ! $this->isAllowed;
    }

    public function requestTypeLabel(): string
    {
        return self::REQUEST_TYPE_LABELS[$this->requestType] ?? ucfirst($this->requestType);
    }

    public function toArray(): array
    {
        return [
            'is_allowed' => $this->isAllowed,
            'request_type' => $this->requestType,
            'request_type_label' => $this->requestTypeLabel(),
            'product_id' => $this->productId,
            'warehouse_id' => $this->warehouseId,
            'on_hand' => $this->onHand,
            'reserved' => $this->reserved,
            'allocated' => $this->allocated,
            'available' => $this->available,
            'requested_quantity' => $this->requestedQuantity,
            'shortfall' => $this->shortfall,
            'message' => $this->message,
        ];
    }
}
