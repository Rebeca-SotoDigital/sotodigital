<?php
declare(strict_types=1);

require_once __DIR__ . '/lead-extractor.php';
require_once __DIR__ . '/lead-validator.php';
require_once __DIR__ . '/lead-store.php';

const SOTO_LEAD_CONFIRMACION = 'CONFIRMAR PROPUESTA';
const SOTO_LEAD_TTL = 48 * 60 * 60;

final class AlmacenamientoPipelineNoDisponible extends RuntimeException
{
}

/**
 * Directorio privado de borradores.
 * En producción se configurará fuera del directorio web.
 */
function pipelineDirectory(): string
{
    $dir = getenv('SOTO_PIPELINE_DIR');

    if (!$dir) {
        $dir = sys_get_temp_dir()
            . '/soto-digital-pipeline-dev';
    }

    if (!is_dir($dir) &&
        !mkdir($dir, 0700, true) &&
        !is_dir($dir)) {
        throw new AlmacenamientoPipelineNoDisponible(
            'No se pudo crear el directorio del pipeline'
        );
    }

    if (!is_writable($dir)) {
        throw new AlmacenamientoPipelineNoDisponible(
            'Directorio del pipeline no escribible'
        );
    }

    return $dir;
}

/**
 * Lee y actualiza el pipeline bajo bloqueo.
 *
 * Utiliza un archivo .lock independiente
 * y una escritura atómica del estado JSON.
 */
function pipelineEstado(
    string $phone,
    callable $operacion
): mixed {
    if (!preg_match('/^[0-9]{8,16}$/', $phone)) {
        throw new InvalidArgumentException(
            'Identificador de cliente no válido'
        );
    }

    $directory = pipelineDirectory();
    $path = $directory . '/' .
        hash('sha256', $phone) . '.json';

    $lockPath = $path . '.lock';

    $oldUmask = umask(0077);

    try {
        $lock = fopen($lockPath, 'c');
    } finally {
        umask($oldUmask);
    }

    if ($lock === false) {
        throw new AlmacenamientoPipelineNoDisponible(
            'No se pudo abrir el bloqueo del pipeline'
        );
    }

    try {
        if (!flock($lock, LOCK_EX)) {
            throw new AlmacenamientoPipelineNoDisponible(
                'No se pudo bloquear el pipeline'
            );
        }

        $state = [];

        if (is_file($path)) {
            $raw = file_get_contents($path);

            if ($raw === false || trim($raw) === '') {
                throw new AlmacenamientoPipelineNoDisponible(
                    'Pipeline vacío o ilegible'
                );
            }

            try {
                $state = json_decode(
                    $raw,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );
            } catch (JsonException $e) {
                throw new AlmacenamientoPipelineNoDisponible(
                    'Pipeline corrupto',
                    0,
                    $e
                );
            }

            if (!is_array($state)) {
                throw new AlmacenamientoPipelineNoDisponible(
                    'Estado del pipeline inválido'
                );
            }
        }

        $result = $operacion($state);

        if (
            !is_array($result) ||
            !array_key_exists('resultado', $result)
        ) {
            throw new LogicException(
                'Operación del pipeline inválida'
            );
        }

        if (empty($result['guardar'])) {
            return $result['resultado'];
        }

        if (
            !isset($result['estado']) ||
            !is_array($result['estado'])
        ) {
            throw new LogicException(
                'Nuevo estado del pipeline inválido'
            );
        }

        $json = json_encode(
            $result['estado'],
            JSON_UNESCAPED_UNICODE |
            JSON_THROW_ON_ERROR
        );

        $temp = tempnam(
            $directory,
            '.pipeline-'
        );

        if ($temp === false) {
            throw new AlmacenamientoPipelineNoDisponible(
                'No se pudo crear archivo temporal'
            );
        }

        try {
            if (!chmod($temp, 0600)) {
                throw new AlmacenamientoPipelineNoDisponible(
                    'No se pudieron proteger los permisos'
                );
            }

            $handle = fopen($temp, 'wb');

            if ($handle === false) {
                throw new AlmacenamientoPipelineNoDisponible(
                    'No se pudo abrir el temporal'
                );
            }

            try {
                $length = strlen($json);
                $written = 0;

                while ($written < $length) {
                    $n = fwrite(
                        $handle,
                        substr($json, $written)
                    );

                    if ($n === false || $n === 0) {
                        throw new AlmacenamientoPipelineNoDisponible(
                            'Escritura incompleta'
                        );
                    }

                    $written += $n;
                }

                if (!fflush($handle)) {
                    throw new AlmacenamientoPipelineNoDisponible(
                        'Error vaciando el búfer'
                    );
                }

                if (
                    function_exists('fsync') &&
                    !fsync($handle)
                ) {
                    throw new AlmacenamientoPipelineNoDisponible(
                        'Error sincronizando el pipeline'
                    );
                }
            } finally {
                fclose($handle);
            }

            if (file_get_contents($temp) !== $json) {
                throw new AlmacenamientoPipelineNoDisponible(
                    'Verificación de escritura fallida'
                );
            }

            if (!rename($temp, $path)) {
                throw new AlmacenamientoPipelineNoDisponible(
                    'No se pudo publicar el pipeline'
                );
            }

        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }

        return $result['resultado'];

    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
