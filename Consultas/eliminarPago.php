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
        throw new Exception("Solo el administrador puede eliminar pagos");
    }

    $d = json_decode(file_get_contents("php://input"), true) ?? [];
    $idPago = (int)($d["idPago"] ?? 0);
    if ($idPago <= 0) {
        http_response_code(400);
        throw new Exception("ID de pago inválido");
    }

    $conexion = (new Conexion())->conectar();
    $st = $conexion->prepare("DELETE FROM pagos_cuotas WHERE idPago = ?");
    $st->execute([$idPago]);

    if ($st->rowCount() === 0) {
        http_response_code(404);
        throw new Exception("El pago no existe");
    }

    echo json_encode(["success" => true, "mensaje" => "Pago eliminado correctamente"]);
} catch (Throwable $e) {
    if (http_response_code() === 200) http_response_code(500);
    echo json_encode(["success" => false, "mensaje" => $e->getMessage()]);
}