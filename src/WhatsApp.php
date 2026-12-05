<?php
declare(strict_types=1);

namespace TuRenta;

/**
 * WhatsApp con un clic (plan Básica): arma un enlace wa.me con el mensaje
 * listo; el dueño solo toca "Enviar" en su celular.
 */
final class WhatsApp
{
    /** Convierte 0991234567 / +593 99 123 4567 / 593991234567 en 593991234567. */
    public static function normalizarTelefono(?string $tel): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $tel);
        if ($d === '') {
            return null;
        }
        if (str_starts_with($d, '593') && strlen($d) === 12) {
            return $d;
        }
        if (str_starts_with($d, '0') && strlen($d) === 10) {
            return '593' . substr($d, 1);
        }
        if (strlen($d) === 9 && $d[0] === '9') {   // 991234567
            return '593' . $d;
        }
        return strlen($d) >= 10 ? $d : null;       // número de otro país
    }

    /** Idioma del cliente final del negocio (negocios.idioma_publico: es o en). Los mensajes a clientes salen en ese idioma. */
    public static function idiomaCliente(): string
    {
        $u = function_exists('usuario') ? usuario() : null;
        return (($u['idioma_publico'] ?? 'es') === 'en') ? 'en' : 'es';
    }

    public static function enlace(?string $telefono, string $mensaje, ?string $idioma = null): ?string
    {
        $n = self::normalizarTelefono($telefono);
        if ($n !== null && function_exists('tukan_tr')) {
            $mensaje = tukan_tr($mensaje, $idioma ?? self::idiomaCliente());   // Idiomas v2: texto al cliente en SU idioma
        }
        return $n === null ? null : 'https://wa.me/' . $n . '?text=' . rawurlencode($mensaje);
    }

    public static function recordatorio(string $cliente, string $salon, \DateTimeInterface $inicio, string $profesional): string
    {
        $dias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
        $dia = $dias[(int) $inicio->format('w')] . ' ' . $inicio->format('j/n');
        $nombre = trim(explode(' ', trim($cliente))[0]);
        return "Hola $nombre, te recordamos tu cita en $salon el $dia a las " . $inicio->format('H:i')
             . " con $profesional. Responde SÍ para confirmar. ¡Te esperamos!";
    }
}
