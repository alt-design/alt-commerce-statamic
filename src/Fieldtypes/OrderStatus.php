<?php

namespace AltDesign\AltCommerceStatamic\Fieldtypes;

/**
 * Shows the order status as a coloured badge. Orders change status through actions, so the field cannot be edited.
 */
class OrderStatus extends BaseFieldType
{
    protected $keywords = ['order', 'status'];
}
