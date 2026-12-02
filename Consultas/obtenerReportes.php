<?php
session_start();
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../Config/conexion.php";

try {
    if ($_SERVER["REQUEST_METHOD"] !== "GET") {
        http_response_code(405);
        throw new Exception("Método no permitido");
    }

    if (!isset($_SESSION["documento"], $_SESSION["rol"])) {
        http_response_code(401);
        throw new Exception("Inicia sesión para consultar los reportes");
    }

    $conexion = (new Conexion())->conectar();

    // 1. Totales globales de préstamos y pagos
    $totalPrestado = (float)$conexion->query(
        "SELECT COALESCE(SUM(ValorPrestamo), 0) FROM prestamos"
    )->fetchColumn();

    $totalPagado = (float)$conexion->query(
        "SELECT COALESCE(SUM(ValorCuota), 0) FROM pagos_cuotas"
    )->fetchColumn();

    $carteraPendiente = max($totalPrestado -$totalPagado, 0);

    // 2. Pagos agrupados por préstamo
    $pagosPorPrestamo = [];
    $stmtPagos =$conexion->query(
        "SELECT idPrestamo, COALESCE(SUM(ValorCuota), 0) AS totalPagado
         FROM pagos_cuotas
         GROUP BY idPrestamo"
    );
    while ($row = $stmtPagos->fetch(PDO::FETCH_ASSOC)) {$pagosPorPrestamo[(string)$row["idPrestamo"]] = (float)$row["totalPagado"];
    }

    // 3. Préstamos agrupados por idAsociado
    $prestamosPorClave = [];
    $stmtPrestamos =$conexion->query(
        "SELECT idPrestamos, idAsociado, COALESCE(ValorPrestamo, 0) AS ValorPrestamo
         FROM prestamos"
    );
    while ($p =$stmtPrestamos->fetch(PDO::FETCH_ASSOC)) {
        $clave = (string)$p["idAsociado"];
        if (!isset($prestamosPorClave[$clave])) {
            $prestamosPorClave[$clave] = [
                "numCreditos"   => 0,
                "totalPrestado" => 0.0,
                "totalPagado"   => 0.0,
            ];
        }
        $idPrest = (string)$p["idPrestamos"];
        $prestamosPorClave[$clave]["numCreditos"] += 1;
        $prestamosPorClave[$clave]["totalPrestado"] += (float)$p["ValorPrestamo"];
        $prestamosPorClave[$clave]["totalPagado"] += $pagosPorPrestamo[$idPrest] ?? 0.0;
    }

    // 4. Asociados y su estado de cuenta / cartera
    $carteraAsociados = [];
    $stmtAsociados =$conexion->query("SELECT * FROM asociados ORDER BY 1 ASC");
    while ($a = $stmtAsociados->fetch(PDO::FETCH_ASSOC)) {$idAsoc = isset($a["idAsociado"]) ? (string)$a["idAsociado"] : "";
        $doc    = isset($a["documento"]) ? (string)$a["documento"] : "";

        $datosPrestamo = $prestamosPorClave[$idAsoc]
            ?? $prestamosPorClave[$doc]
            ?? ["numCreditos" => 0, "totalPrestado" => 0.0, "totalPagado" => 0.0];

        $numCreditos   = (int)$datosPrestamo["numCreditos"];
        $totalPrestAso = (float)$datosPrestamo["totalPrestado"];
        $totalPagAso   = (float)$datosPrestamo["totalPagado"];
        $saldoPendAso  = max($totalPrestAso -$totalPagAso, 0.0);

        $nombres        = trim((string)($a["nombres"] ?? ""));
        $apellidos      = trim((string)($a["apellidos"] ?? ""));
        $nombreCompleto = trim($nombres . " " . $apellidos);

        $carteraAsociados[] = [
            "idAsociado"     => $a["idAsociado"] ?? null,
            "documento"      => $doc !== "" ? $doc :$idAsoc,
            "asociado"       => $nombreCompleto !== "" ? $nombreCompleto : ($a["nombre"] ?? "—"),
            "telefono"       => $a["telefono"] ?? "—",
            "numCreditos"    => $numCreditos,
            "totalPrestado"  => $totalPrestAso,
            "totalPagado"    => $totalPagAso,
            "saldoPendiente" => $saldoPendAso,
        ];
    }

    // 5. Participantes por actividad
    $participantesPorAct = [];
    $tieneParticipantes =$conexion->query("SHOW TABLES LIKE 'actividades_asociado'")->fetchColumn();
    if ($tieneParticipantes) {
        $rowsPart =$conexion->query("SELECT * FROM actividades_asociado")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rowsPart as$rp) {
            $idAct =$rp["idactividad"] ?? $rp["idActividad"] ?? $rp["id_actividad"] ?? null;
            if ($idAct !== null) {
                $k = (string)$idAct;
                $participantesPorAct[$k] = ($participantesPorAct[$k] ?? 0) + 1;
            }
        }
    }

    // 6. Actividades
    $actividades = [];$recaudoActividades = 0.0;

    $sqlActividades = "
        SELECT
            idactividad,
            COALESCE(nombreActividad, '') AS actividad,
            COALESCE(FechaEvento, '') AS fecha,
            COALESCE(municipio, '—') AS municipio,
            COALESCE(TotalRecaudo, 0) AS totalRecaudado
        FROM actividades
        ORDER BY FechaEvento DESC, idactividad DESC
    ";
    $rowsAct = $conexion->query($sqlActividades)->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rowsAct as$act) {
        $idAct       = (string)$act["idactividad"];
        $recaudoFila = (float)($act["totalRecaudado"] ?? 0);
        $recaudoActividades +=$recaudoFila;

        $actividades[] = [
            "idactividad"    => (int)$act["idactividad"],
            "actividad"      => $act["actividad"],
            "fecha"          => $act["fecha"],
            "municipio"      => $act["municipio"],
            "totalRecaudado" => $recaudoFila,
            "participantes"  => $participantesPorAct[$idAct] ?? 0,
        ];
    }

    http_response_code(200);
    echo json_encode([
        "success" => true,
        "kpis" => [
            "totalPrestado"      => $totalPrestado,
            "totalPagado"        => $totalPagado,
            "carteraPendiente"   => $carteraPendiente,
            "recaudoActividades" => $recaudoActividades,
        ],
        "carteraAsociados" => $carteraAsociados,
        "actividades"      => $actividades,
    ]);
} catch (Throwable $e) {
    if (http_response_code() === 200) {
        http_response_code(500);
    }
    echo json_encode([
        "success" => false,
        "mensaje" => $e->getMessage(),
    ]);
}