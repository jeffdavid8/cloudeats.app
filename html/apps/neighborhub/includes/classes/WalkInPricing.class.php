<?php

if (!defined('MB_RUNNING')) {
    exit;
}

final class WalkInPricing
{
    public static function cents($amount, bool $allowNegative = false): int
    {
        if (!is_string($amount) && !is_int($amount) && !is_float($amount)) {
            throw new InvalidArgumentException('Invalid monetary amount.');
        }
        $value = (string) $amount;
        if (!preg_match('/^(-?)(\d{1,8})(?:\.(\d{1,2}))?$/D', $value, $matches)) {
            throw new InvalidArgumentException('Invalid monetary amount.');
        }
        $cents = (int) $matches[2] * 100 + (int) str_pad($matches[3] ?? '', 2, '0');
        if ($matches[1] === '-') {
            if (!$allowNegative) {
                throw new InvalidArgumentException('Negative monetary amount.');
            }
            $cents = -$cents;
        }
        return $cents;
    }

    public static function priceItem(array $product, $choices): int
    {
        $price = self::cents($product['price']);
        $metadata = $product['meta'] ?? null;
        if (is_string($metadata)) {
            $metadata = json_decode($metadata, true, 512, JSON_THROW_ON_ERROR);
        }
        if ($metadata !== null && !is_array($metadata)) {
            throw new UnexpectedValueException('Invalid product configuration.');
        }
        $steps = $metadata['form_builder']['steps'] ?? [];
        if (!is_array($steps)) {
            throw new UnexpectedValueException('Invalid product customization steps.');
        }
        if ($choices === null) {
            $choices = [];
        }
        if (!is_array($choices)) {
            throw new InvalidArgumentException('Invalid product customizations.');
        }

        $seen = [];
        foreach ($steps as $step) {
            if (!is_array($step) || !isset($step['id']) || !is_string($step['id']) || $step['id'] === ''
                || isset($seen[$step['id']]) || !isset($step['options']) || !is_array($step['options'])) {
                throw new UnexpectedValueException('Invalid product customization configuration.');
            }
            $id = $step['id'];
            $seen[$id] = true;
            $type = $step['type'] ?? 'radio';
            if (!in_array($type, ['radio', 'checkbox', 'add-subtract-widget'], true)) {
                throw new UnexpectedValueException('Unsupported product customization type.');
            }
            $selected = $choices[$id] ?? ($type === 'radio' ? null : []);
            if ($type === 'radio') {
                if ($selected !== null && !is_string($selected)) {
                    throw new InvalidArgumentException('Invalid radio selection.');
                }
                if (!empty($step['required']) && ($selected === null || $selected === '')) {
                    throw new InvalidArgumentException('A required selection is missing.');
                }
                $selected = $selected === null ? [] : [$selected];
            } elseif (!is_array($selected)) {
                throw new InvalidArgumentException('Invalid customization selections.');
            } elseif ($type === 'checkbox' && (!array_is_list($selected) || count($selected) !== count(array_unique($selected, SORT_REGULAR)))) {
                throw new InvalidArgumentException('Invalid checkbox selections.');
            }

            $options = [];
            foreach ($step['options'] as $option) {
                if (!is_array($option) || !isset($option['name']) || !is_string($option['name'])
                    || $option['name'] === '' || isset($options[$option['name']])) {
                    throw new UnexpectedValueException('Invalid product customization option.');
                }
                $options[$option['name']] = true;
                $modifier = self::cents($option['price'] ?? 0, true);
                if ($type === 'add-subtract-widget') {
                    $quantity = $selected[$option['name']] ?? 0;
                    $max = $option['max_quantity'] ?? 20;
                    if (!is_int($quantity) || !is_numeric($max) || $quantity < 0 || $quantity > (int) $max) {
                        throw new InvalidArgumentException('Invalid customization quantity.');
                    }
                    $price += $modifier * $quantity;
                } else {
                    $isSelected = in_array($option['name'], $selected, true);
                    if ($isSelected && empty($option['included'])) {
                        $price += $modifier;
                    } elseif ($type === 'checkbox' && !$isSelected && !empty($option['included'])) {
                        $price -= $modifier;
                    }
                }
            }
            foreach ($type === 'add-subtract-widget' ? array_keys($selected) : $selected as $optionName) {
                if (!is_string($optionName) || !isset($options[$optionName])) {
                    throw new InvalidArgumentException('Unknown customization option.');
                }
            }
        }
        foreach ($choices as $id => $_) {
            if (!isset($seen[$id])) {
                throw new InvalidArgumentException('Unknown customization step.');
            }
        }
        return max(0, $price);
    }

    public static function tax(int $subtotalCents): int
    {
        if ($subtotalCents < 0) {
            throw new InvalidArgumentException('Invalid subtotal.');
        }
        return intdiv($subtotalCents * 825 + 5000, 10000);
    }
}
