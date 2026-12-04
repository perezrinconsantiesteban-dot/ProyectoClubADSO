<?php
session_start();
header("Content-Type: application/json; charset=UTF-8");
require_once __DIR__ . "/../Config/conexion.php";

try {
    if (!isset($_SESSION["documento"], $_SESSION["rol"])) {
        http_response_code(401);
        throw new Exception("Inicia sesión");
    }

    $conexion = (new Conexion())->conectar();
    $esAdmin = strtolower(trim($_SESSION["rol"])) === "admin";

    $sql = "SELECT
                p.idPago,
                p.ValorCuota,
                p.FechaPago,
                p.idPrestamo,
                CONCAT(a.nombres, ' ', a.apellidos) AS asociado,
                a.documento
            FROM pagos_cuotas p
            INNER JOIN prestamos pr ON p.idPrestamo = pr.idPrestamos
            INNER JOIN asociados a ON (pr.idAsociado = a.documento OR pr.idAsociado = a.idAsociado)";

    if (!$esAdmin) {
        $sql .= " WHERE a.documento = :documento";
    }

    $sql .= " ORDER BY p.FechaPago DESC, p.idPago DESC";

    $stmt = $conexion->prepare($sql);
    if (!$esAdmin) {
        $stmt->execute([":documento" => $_SESSION["documento"]]);
    } else {
        $stmt->execute();
    }

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $pagos = array_map(fn($r) => [
        "idPago"     => (int)$r["idPago"],
        "asociado"   => $r["asociado"],
        "documento"  => $r["documento"],
        "valorCuota" => (float)$r["ValorCuota"],
        "fechaPago"  => $r["FechaPago"],
        "idPrestamo" => (int)$r["idPrestamo"],
    ], $rows);

    echo json_encode([
        "success" => true,
        "esAdmin" => $esAdmin,
        "pagos"   => $pagos
    ]);
} catch (Throwable $e) {
    if (http_response_code() === 200) http_response_code(500);
    echo json_encode(["success" => false, "mensaje" => $e->getMessage()]);
}