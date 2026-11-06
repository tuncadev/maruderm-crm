<?php

namespace App;

/** Shared identity policy, never an authorization boundary or proof of a legal identity. */
class CustomerIdentity
{
    public static function phone(string $value): string
    {
        $digits = preg_replace('/\D/', '', $value) ?? '';
        if (strlen($digits) === 9) {
            return '380'.$digits;
        }
        if (strlen($digits) === 10 && str_starts_with($digits, '0')) {
            return '38'.$digits;
        }
        if (strlen($digits) >= 10 && strlen($digits) <= 15) {
            return $digits;
        }

        return '';
    }

    public static function key(array $row): ?string
    {
        $phone = self::phone((string) ($row['contact']['phone'] ?? ''));
        if ($phone !== '') {
            return 'phone:'.$phone;
        }
        $email = mb_strtolower(trim((string) ($row['contact']['email'] ?? '')));
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'email:'.$email;
        }
        $name = mb_strtolower(trim((string) ($row['customer'] ?? '')));

        return $name === '' ? null : 'name:'.SourceIdentity::account($row).':'.$name;
    }
}
