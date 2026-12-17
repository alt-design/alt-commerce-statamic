<?php

namespace AltDesign\AltCommerceStatamic\CP\Actions;

use AltDesign\AltCommerce\Enum\OrderStatus;
use AltDesign\AltCommerceStatamic\Commerce\Order\StatamicOrder;


class UpdateOrderStatusToRefunded extends OrderAction
{

    public $fields = [
        'refund_note' => [
            'type' => 'text',
            'validate' => 'sometimes|string',
        ]
    ];

    protected $dangerous = true;

    protected bool $allowMultiple = false;

    public function warningText()
    {
        return 'This changes the status only and does not send any money back. Make the refund with your payment provider. The status cannot be changed again afterwards.';
    }

    public static function title()
    {
        return 'Mark as refunded';
    }

    protected function runOnOrder(StatamicOrder $order, $values): void
    {
        $order->status = OrderStatus::REFUNDED;
        $log = $order->addLog(empty($values['refund_note']) ? 'Order marked as refunded' : 'Order marked as refunded: '.$values['refund_note']);

        $this->callbackData['actions'][] = [
            'type' => 'status-updated',
            'status' => OrderStatus::REFUNDED->value,
            'order_id' => $order->id
        ];

        $this->callbackData['actions'][] = [
            'type' => 'log-added',
            'log' => json_encode($log),
            'order_id' => $order->id,
        ];

        $this->orderRepository->save($order);
    }

    protected function result(): array
    {
        return [
            'message' => 'Order marked as refunded'
        ];
    }

    protected function visibleToOrder(StatamicOrder $order): bool
    {
        return $order->status === OrderStatus::COMPLETE;
    }

}