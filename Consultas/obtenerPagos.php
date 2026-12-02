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

    $rows = $conexion->query(
        "SELECT idPago, ValorCuota, FechaPago, idPrestamo
         FROM pagos_cuotas
         ORDER BY FechaPago DESC, idPago DESC"
    )->fetchAll(PDO::FETCH_ASSOC);

    $pagos = array_map(fn($r) => [
        "idPago"     => (int)$r["idPago"],
        "valorCuota" => (float)$r["ValorCuota"],
        "fechaPago"  => $r["FechaPago"],
        "idPrestamo" => (int)$r["idPrestamo"],
    ], $rows);

    echo json_encode(["success" => true, "pagos" => $pagos]);
} catch (Throwable $e) {
    if (http_response_code() === 200) http_response_code(500);
    echo json_encode(["success" => false, "mensaje" => $e->getMessage()]);
}