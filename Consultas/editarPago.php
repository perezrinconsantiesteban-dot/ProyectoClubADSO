<?php
session_start();
header("Content-Type: application/json; charset=UTF-8");
require_once __DIR__ . "/../Config/conexion.php";

try {
    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        http_response_code(405);
        throw new Exception("Método no permitido");
    }
    if (!isset($_SESSION["documento"], $_SESSION["rol"])) {
        http_response_code(401);
        throw new Exception("Inicia sesión");
    }
    if (strtolower(trim($_SESSION["rol"])) !== "admin") {
        http_response_code(403);
        throw new Exception("Solo el administrador puede editar pagos");
    }

    $d = json_decode(file_get_contents("php://input"), true) ?? [];
    $idPago     = (int)($d["idPago"] ?? 0);
    $valor      = (float)($d["valorCuota"] ?? 0);
    $fecha      = trim($d["fechaPago"] ?? "");
    $idPrestamo = (int)($d["idPrestamo"] ?? 0);

    if ($idPago <= 0 || $valor <= 0 || $fecha === "" || $idPrestamo <= 0) {
        http_response_code(400);
        throw new Exception("Datos incompletos o inválidos");
    }

    $conexion = (new Conexion())->conectar();

    $st = $conexion->prepare("SELECT ValorPrestamo FROM prestamos WHERE idPrestamos = ?");
    $st->execute([$idPrestamo]);
    $prestado = $st->fetchColumn();
    if ($prestado === false) {
        http_response_code(404);
        throw new Exception("El préstamo $idPrestamo no existe");
    }

    // Suma de los demás pagos del préstamo (sin contar el que se edita)
    $st = $conexion->prepare(
        "SELECT COALESCE(SUM(ValorCuota), 0) FROM pagos_cuotas WHERE idPrestamo = ? AND idPago <> ?"
    );
    $st->execute([$idPrestamo, $idPago]);
    $saldo = (float)$prestado - (float)$st->fetchColumn();

    if ($valor > $saldo) {
        http_response_code(400);
        throw new Exception("El pago supera el saldo pendiente del préstamo ($" . number_format($saldo, 0, ",", ".") . ")");
    }

    $st = $conexion->prepare(
        "UPDATE pagos_cuotas SET ValorCuota = ?, FechaPago = ?, idPrestamo = ? WHERE idPago = ?"
    );
    $st->execute([$valor, $fecha, $idPrestamo, $idPago]);

    echo json_encode(["success" => true, "mensaje" => "Pago actualizado correctamente"]);
} catch (Throwable $e) {
    if (http_response_code() === 200) http_response_code(500);
    echo json_encode(["success" => false, "mensaje" => $e->getMessage()]);
}