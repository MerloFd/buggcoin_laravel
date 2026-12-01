<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * Amounts typed by the owner ("52,90", "1.234,56", "R$ 10", "10.5") → integer cents,
 * never through a float.
 */
final class TypedAmount
{
    /**
     * @throws ValidationException under $field when the amount is not above zero
     */
    public static function toCents(string $amount, string $field = 'amount'): int
    {
        $clean = preg_replace('/[^\d,.]/', '', $amount) ?? '';

        // The last separator followed by 1–2 digits is the decimal one; the others group thousands.
        if (preg_match('/^(.*?)[,.](\d{1,2})$/', $clean, $parts) === 1) {
            $whole = preg_replace('/\D/', '', $parts[1]) ?? '';
            $fraction = str_pad($parts[2], 2, '0');
        } else {
            $whole = preg_replace('/\D/', '', $clean) ?? '';
            $fraction = '00';
        }

        $cents = (int) (($whole === '' ? '0' : $whole).$fraction);

        if ($cents <= 0 || $cents > 99_999_999_99) {
            throw ValidationException::withMessages([$field => 'Informe um valor maior que zero.']);
        }

        return $cents;
    }
}
