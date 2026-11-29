<?php
declare(strict_types=1);

namespace TuRenta;

use DateTimeImmutable;
use PDO;

/**
 * Operaciones de SOLO LECTURA del conector con el Panel Tukán Central (29 nov 2026, bot de soporte de WhatsApp).
 * Se piden por «ejecutar» como las demás, pero NO escriben nada (ni siquiera la bitácora ni la clave de la operación) y devuelven
 * resultado.mensajes: una lista de textos listos para WhatsApp (cada uno de 3500 letras o menos, 6 como máximo, en español).
 * Siempre acotadas al negocio del pedido (cliente_id): nunca ven datos de otro negocio.
 *
 *   consultar_agenda  datos: desde? y hasta? (AAAA-MM-DD; por defecto de hoy a 14 días). Eventos del negocio en esas fechas.
 */
final class TukanCentralLectura
{
    public const OPERACIONES = ['consultar_agenda'];
    public const MAX_TEXTO = 3500;
    public const MAX_MENSAJES = 6;
    public const DIAS_AGENDA = 14;
    public const DIAS_AGENDA_MAX = 92;

    /** Hace la operación de lectura. Devuelve ['mensaje' => texto corto, 'resultado' => [... 'mensajes' => [...]]]. */
    public static function ejecutar(PDO $db, string $accion, int $negocioId, array $datos, DateTimeImmutable $hoy): array
    {
        return match ($accion) {
            'consultar_agenda' => self::agenda($db, $negocioId, $datos, $hoy),
        };
    }

    // ------------------------------------------------------------------
    // consultar_agenda
    // ------------------------------------------------------------------

    private static function agenda(PDO $db, int $negocioId, array $d, DateTimeImmutable $hoy): array
    {
        $desde = self::fecha($d, 'desde') ?? $hoy->format('Y-m-d');
        $hasta = self::fecha($d, 'hasta') ?? (new DateTimeImmutable($desde))->modify('+' . self::DIAS_AGENDA . ' days')->format('Y-m-d');
        if ($hasta < $desde) [$desde, $hasta] = [$hasta, $desde];
        if ((new DateTimeImmutable($desde))->diff(new DateTimeImmutable($hasta))->days > self::DIAS_AGENDA_MAX) {
            $hasta = (new DateTimeImmutable($desde))->modify('+' . self::DIAS_AGENDA_MAX . ' days')->format('Y-m-d');
        }
        $nombre = self::nombreNegocio($db, $negocioId);
        $titulo = '*' . mb_strtoupper($nombre) . ' — AGENDA DE EVENTOS*' . "\n" . self::diaLargo($desde) . ' al ' . self::diaLargo($hasta);

        // Los eventos perdidos y cancelados no ocupan la agenda
        $todos = (new Eventos($db))->lista($negocioId, ['desde' => $desde, 'hasta' => $hasta], 500);
        $evs = array_values(array_filter($todos, fn($e) => !in_array($e['estado'], ['perdido', 'cancelado'], true)));
        if (!$evs) {
            $m = $titulo . "\n\nNo hay eventos en la agenda en esas fechas. 🎉\nPara ver otras fechas escribe, por ejemplo: *agenda 2026-12-01 al 2026-12-31*.";
            return ['mensaje' => 'No hay eventos en esas fechas.', 'resultado' => ['mensajes' => [$m], 'total' => 0, 'desde' => $desde, 'hasta' => $hasta, 'eventos' => []]];
        }
        $icono = ['consulta' => '❓', 'cotizado' => '📝', 'separado' => '🔒', 'confirmado' => '✅', 'realizado' => '🏁'];
        $bloques = [];
        $dia = '';
        $lista = [];
        foreach ($evs as $e) {
            $cab = $e['fecha'] !== $dia ? '*' . mb_strtoupper(self::diaLargo($e['fecha'])) . '*' . "\n" : '';
            $dia = $e['fecha'];
            $tipo = Eventos::TIPOS[$e['tipo']] ?? $e['tipo'];
            $est = Eventos::ESTADOS[$e['estado']] ?? $e['estado'];
            $total = (float) $e['total'];
            $pagado = (float) $e['pagado'];
            $l = ($icono[$e['estado']] ?? '📅') . ' ' . substr((string) $e['hora_inicio'], 0, 5) . '–' . substr((string) $e['hora_fin'], 0, 5) . ' · *' . $e['nombre'] . '*'
                . "\n   " . $tipo . ' · ' . (int) $e['invitados'] . ' invitados · ' . $est
                . ($e['espacios'] ? "\n   " . $e['espacios'] : '')
                . "\n   Cliente: " . $e['cliente']
                . ($total > 0 ? "\n   Total " . self::dinero($total) . ' · pagado ' . self::dinero($pagado) . ($total - $pagado > 0.004 ? ' · saldo ' . self::dinero($total - $pagado) : ' · al día') : '');
            $bloques[] = $cab . $l;
            $lista[] = ['id' => (int) $e['id'], 'codigo' => $e['codigo'], 'fecha' => $e['fecha'], 'hora_inicio' => substr((string) $e['hora_inicio'], 0, 5),
                        'hora_fin' => substr((string) $e['hora_fin'], 0, 5), 'nombre' => $e['nombre'], 'tipo' => $e['tipo'], 'estado' => $e['estado'],
                        'invitados' => (int) $e['invitados'], 'cliente' => $e['cliente'], 'espacios' => $e['espacios']];
        }
        [$mensajes, $incluidos] = self::empaquetar($titulo, $bloques, 'Agenda de ' . $nombre . ': solo se leen los datos, no se cambia nada.');
        return ['mensaje' => count($evs) . ' evento(s) en la agenda.',
                'resultado' => ['mensajes' => $mensajes, 'total' => count($evs), 'incluidos' => $incluidos, 'desde' => $desde, 'hasta' => $hasta, 'eventos' => $lista]];
    }

    // ------------------------------------------------------------------
    // Ayudas comunes
    // ------------------------------------------------------------------

    /**
     * Arma los textos de WhatsApp: la cabecera en el primero, los bloques sin partirlos, 3500 letras o menos cada uno y 6 como máximo.
     * Si no caben todos, el último avisa cuántos faltan. Devuelve [mensajes, cuántos bloques entraron].
     */
    public static function empaquetar(string $cabecera, array $bloques, string $pie = ''): array
    {
        $reserva = 260;   // lugar para el aviso de «faltan N» y el pie del último mensaje
        $limite = self::MAX_TEXTO - $reserva;
        $mensajes = [];
        $act = $cabecera;
        $entran = 0;
        foreach ($bloques as $b) {
            $b = mb_substr($b, 0, 700);
            if (mb_strlen($act) + mb_strlen($b) + 2 > $limite) {
                if (count($mensajes) + 1 >= self::MAX_MENSAJES) break;
                $mensajes[] = $act;
                $act = '*(continúa)*';
            }
            $act .= "\n\n" . $b;
            $entran++;
        }
        $faltan = count($bloques) - $entran;
        if ($faltan > 0) $act .= "\n\n… y " . $faltan . ' más que no caben aquí. Para verlos, pide un rango de fechas más corto.';
        if ($pie !== '') $act .= "\n\n_" . mb_substr($pie, 0, 150) . '_';
        $mensajes[] = $act;
        return [array_map(fn($m) => mb_substr($m, 0, self::MAX_TEXTO), $mensajes), $entran];
    }

    private static function fecha(array $d, string $k): ?string
    {
        $v = $d[$k] ?? null;
        if ($v === null || $v === '') return null;
        $f = is_string($v) ? DateTimeImmutable::createFromFormat('!Y-m-d', $v) : false;
        if (!$f || $f->format('Y-m-d') !== $v) throw TukanCentralError::campo('datos.' . $k, "\"$k\" debe ser una fecha como 2026-12-05.");
        return $v;
    }

    private static function nombreNegocio(PDO $db, int $negocioId): string
    {
        $st = $db->prepare('SELECT nombre FROM negocios WHERE id = ?');
        $st->execute([$negocioId]);
        return (string) ($st->fetchColumn() ?: 'TuRenta');
    }

    public static function diaLargo(string $f): string
    {
        $t = strtotime($f);
        $dd = ['', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'][(int) date('N', $t)];
        $m = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'][(int) date('n', $t)];
        return $dd . ' ' . (int) date('j', $t) . ' de ' . $m;
    }

    private static function dinero(float $v): string
    {
        return '$' . number_format($v, 2, ',', '.');
    }
}
