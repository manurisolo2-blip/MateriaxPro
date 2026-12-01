<?php

if (!function_exists('badge_polimero_class')) {
    function badge_polimero_class(string $tipo): string
    {
        $t = mb_strtolower($tipo, 'UTF-8');
        return match (true) {
            str_contains($t, 'pe') || str_contains($t, 'polietileno')   => 'badge-polimero-pe',
            str_contains($t, 'pp') || str_contains($t, 'polipropileno') => 'badge-polimero-pp',
            str_contains($t, 'pvc')                                     => 'badge-polimero-pvc',
            str_contains($t, 'abs')                                     => 'badge-polimero-abs',
            str_contains($t, 'nylon') || str_contains($t, 'pa')         => 'badge-polimero-nylon',
            str_contains($t, 'pet')                                     => 'badge-polimero-pet',
            str_contains($t, 'pallet') || str_contains($t, 'equipamiento') => 'badge-polimero-equipamiento',
            default => 'badge-polimero-default',
        };
    }
}

if (!function_exists('badge_estado_class')) {
    function badge_estado_class(string $estado): string
    {
        return match ($estado) {
            'Reservado' => 'badge-reservado',
            'Vendido'   => 'badge-vendido',
            default     => 'badge-disponible',
        };
    }
}

if (!function_exists('badge_transaccion_class')) {
    function badge_transaccion_class(string $estado): string
    {
        return match ($estado) {
            'aprobada', 'completada'                                      => 'badge-success',
            'solicitada', 'en_evaluacion', 'pesaje_balanza', 'en_transito' => 'badge-warning',
            'rechazada', 'cancelada'                                      => 'badge-danger',
            default                                                       => 'badge-polimero-default',
        };
    }
}

if (!function_exists('label_transaccion_estado')) {
    function label_transaccion_estado(string $estado): string
    {
        return [
            'solicitada'     => 'Solicitud Pendiente',
            'en_evaluacion'  => 'En Evaluación',
            'aprobada'       => 'Aprobada (Reservado)',
            'pesaje_balanza' => 'En Báscula',
            'en_transito'    => 'En Tránsito',
            'completada'     => 'Completada',
            'rechazada'      => 'Rechazada',
            'cancelada'      => 'Cancelada',
        ][$estado] ?? ucfirst($estado);
    }
}

if (!function_exists('badge_pago_class')) {
    function badge_pago_class(string $estado): string
    {
        return match ($estado) {
            'aprobado'              => 'badge-success',
            'iniciado', 'pendiente' => 'badge-warning',
            'rechazado', 'cancelado'=> 'badge-danger',
            default                 => 'badge-secondary',
        };
    }
}

if (!function_exists('label_pago_estado')) {
    function label_pago_estado(string $estado): string
    {
        return [
            'iniciado'  => 'Checkout Iniciado',
            'aprobado'  => 'Pago Aprobado',
            'pendiente' => 'Pendiente de Acreditación',
            'rechazado' => 'Pago Rechazado',
            'cancelado' => 'Cancelado',
        ][$estado] ?? ucfirst($estado);
    }
}

if (!function_exists('label_modalidad_retiro')) {
    function label_modalidad_retiro(string $modalidad): string
    {
        return [
            'retiro_comprador_planta' => 'Retira Comprador en Planta',
            'entrega_vendedor'        => 'Entrega Vendedor',
            'flete_convenido'         => 'Flete a Convenir',
        ][$modalidad] ?? $modalidad;
    }
}

if (!function_exists('format_kg')) {
    function format_kg(float|int|string|null $kg): string
    {
        return number_format((float) $kg, 0, ',', '.') . ' kg';
    }
}

if (!function_exists('format_precio')) {
    function format_precio(float|int|string|null $precio): string
    {
        return '$' . number_format((float) $precio, 2, ',', '.');
    }
}

if (!function_exists('nav_attr')) {
    function nav_attr(bool $isActive): string
    {
        return $isActive ? 'class="active" aria-current="page"' : '';
    }
}

if (!function_exists('contar_mensajes_no_leidos')) {
    function contar_mensajes_no_leidos(): int
    {
        $userId = (int) session()->get('user_id');
        if ($userId <= 0) {
            return 0;
        }
        try {
            return (new \App\Models\MensajeModel())->contarNoLeidos($userId);
        } catch (\Throwable) {
            return 0;
        }
    }
}

if (!function_exists('current_theme')) {
    function current_theme(): string
    {
        $raw = $_COOKIE['mx_theme'] ?? null;
        if ($raw === null) {
            try {
                $raw = \Config\Services::request()->getCookie('mx_theme');
            } catch (\Throwable) {
                $raw = null;
            }
        }

        return strtolower(trim((string) $raw)) === 'dark' ? 'dark' : 'light';
    }
}
