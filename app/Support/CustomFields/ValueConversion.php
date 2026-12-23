<?php

declare(strict_types=1);

namespace App\Support\CustomFields;

use App\Models\CustomField;
use App\Models\CustomFieldValue;

/**
 * Valori già salvati nelle anomalie quando cambia la definizione di un campo:
 * quali si convertono nel nuovo formato e quali non andrebbero più bene.
 */
final class ValueConversion
{
    /**
     * @param  array<int, string>  $converted  id del valore => nuovo testo da salvare
     * @param  int  $invalid  valori non più ammessi
     * @param  list<string>  $examples
     */
    private function __construct(public readonly array $converted, public readonly int $invalid, public readonly array $examples) {}

    public static function plan(CustomField $old, CustomField $new): self
    {
        $keys = ['type', 'possible_values', 'valid_regexp', 'length_min', 'length_max'];
        if ($old->only($keys) === $new->only($keys)) {
            return new self([], 0, []);
        }

        $converted = [];
        $examples = [];
        $invalid = 0;
        foreach (CustomFieldValue::query()->where('custom_field_id', $old->id)->lazyById(500) as $row) {
            try {
                $value = CustomFields::normalize($new, self::raw($old, $new, $row->value));
            } catch (\InvalidArgumentException) {
                $value = null;
            }
            if ($value === null) {
                $invalid++;
                $shown = CustomFields::display($old, $row->value);
                if (count($examples) < 3 && ! in_array($shown, $examples, true)) {
                    $examples[] = $shown;
                }
            } elseif ($value !== $row->value) {
                $converted[$row->id] = $value;
            }
        }

        return new self($converted, $invalid, $examples);
    }

    /**
     * @return string|list<string>
     */
    private static function raw(CustomField $old, CustomField $new, string $value): string|array
    {
        $wasMulti = in_array($old->type, CustomFields::MULTI, true);
        if (in_array($new->type, CustomFields::MULTI, true)) {
            return $wasMulti ? CustomFields::selected($value) : [$value];
        }

        return $wasMulti ? implode(', ', CustomFields::selected($value)) : $value;
    }
}
