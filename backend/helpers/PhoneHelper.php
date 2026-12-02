<?php

declare(strict_types=1);

function password_reset_phone_variants(string $phone): array
{
    $phone = preg_replace('/[\s()-]+/', '', $phone);
    $digits = ltrim($phone, '+');
    $variants = [$phone, $digits];

    if (str_starts_with($digits, '0')) {
        $variants[] = '62' . substr($digits, 1);
        $variants[] = '+62' . substr($digits, 1);
    } elseif (str_starts_with($digits, '62')) {
        $variants[] = '0' . substr($digits, 2);
        $variants[] = '+' . $digits;
    }

    return array_values(array_unique($variants));
}

function normalize_phone_to_62(string $phone): string
{
    $normalized = preg_replace('/[\s()-]+/', '', trim($phone));
    if (!preg_match('/^\+?[0-9]+$/', $normalized)) {
        throw new InvalidArgumentException('Nomor WhatsApp tidak valid.');
    }

    $digits = ltrim($normalized, '+');
    if (str_starts_with($digits, '0')) {
        $digits = '62' . substr($digits, 1);
    } elseif (str_starts_with($digits, '8')) {
        $digits = '62' . $digits;
    } elseif (!str_starts_with($digits, '62')) {
        throw new InvalidArgumentException('Nomor WhatsApp harus menggunakan format Indonesia.');
    }

    if (!preg_match('/^62[0-9]{8,13}$/', $digits)) {
        throw new InvalidArgumentException('Nomor WhatsApp tidak valid.');
    }

    return $digits;
}
