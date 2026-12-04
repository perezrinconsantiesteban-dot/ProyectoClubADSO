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
        throw new Exception("Inicia sesión para registrar pagos");
    }

    $datos = json_decode(file_get_contents("php://input"), true);
    if (!is_array($datos)) {
        http_response_code(400);
        throw new Exception("Datos inválidos");
    }

    $valorCuota = $datos["valorCuota"] ?? null;
    $fechaPago  = trim((string)($datos["fechaPago"] ?? ""));
    $idPrestamo = $datos["idPrestamo"] ?? null;

    if (!is_numeric($valorCuota) || (float)$valorCuota <= 0) {
        http_response_code(400);
        throw new Exception("El valor de la cuota debe ser mayor a 0");
    }

    if ($fechaPago === "") {
        http_response_code(400);
        throw new Exception("La fecha de pago es obligatoria");
    }

    if (!filter_var($idPrestamo, FILTER_VALIDATE_INT) || (int)$idPrestamo <= 0) {
        http_response_code(400);
        throw new Exception("El ID del préstamo no es válido");
    }

    $conexion = (new Conexion())->conectar();
    $esAdmin = strtolower(trim($_SESSION["rol"])) === "admin";

    // Verificar que el préstamo exista y obtener su valor y dueño
    $check = $conexion->prepare(
        "SELECT pr.ValorPrestamo, a.documento
         FROM prestamos pr
         INNER JOIN asociados a ON (pr.idAsociado = a.documento OR pr.idAsociado = a.idAsociado)
         WHERE pr.idPrestamos = :idPrestamo"
    );
    $check->execute([":idPrestamo" => (int)$idPrestamo]);
    $prestamo = $check->fetch(PDO::FETCH_ASSOC);

    if (!$prestamo) {
        http_response_code(400);
        throw new Exception("El préstamo con ID " . (int)$idPrestamo . " no existe");
    }

    // El asociado solo puede pagar sus propios préstamos
    if (!$esAdmin && (string)$prestamo["documento"] !== (string)$_SESSION["documento"]) {
        http_response_code(403);
        throw new Exception("Solo puedes registrar pagos de tus propios préstamos");
    }

    $prestado = $prestamo["ValorPrestamo"];

    // Validar que el pago no supere el saldo pendiente
    $sumaPagos = $conexion->prepare("SELECT COALESCE(SUM(ValorCuota), 0) FROM pagos_cuotas WHERE idPrestamo = :idPrestamo");
    $sumaPagos->execute([":idPrestamo" => (int)$idPrestamo]);
    $saldo = (float)$prestado - (float)$sumaPagos->fetchColumn();

    if ((float)$valorCuota > $saldo) {
        http_response_code(400);
        throw new Exception("El pago supera el saldo pendiente del préstamo ($" . number_format($saldo, 0, ",", ".") . ")");
    }

    $sql = "INSERT INTO pagos_cuotas (ValorCuota, FechaPago, idPrestamo)
            VALUES (:valorCuota, :fechaPago, :idPrestamo)";

    $stmt = $conexion->prepare($sql);
    $stmt->execute([
        ":valorCuota" => (float)$valorCuota,
        ":fechaPago"  => $fechaPago,
        ":idPrestamo" => (int)$idPrestamo,
    ]);

    http_response_code(201);
    echo json_encode([
        "success" => true,
        "idPago"  => $conexion->lastInsertId(),
        "mensaje" => "Pago registrado correctamente"
    ]);
} catch (PDOException $e) {
    if (($e->errorInfo[1] ?? 0) == 1452) {
        http_response_code(400);
        echo json_encode([
            "success" => false,
            "mensaje" => "El ID del préstamo no existe"
        ]);
    } else {
        http_response_code(500);
        echo json_encode([
            "success" => false,
            "mensaje" => "Error en la base de datos: " . $e->getMessage()
        ]);
    }
} catch (Throwable $e) {
    if (http_response_code() === 200) {
        http_response_code(500);
    }
    echo json_encode([
        "success" => false,
        "mensaje" => $e->getMessage()
    ]);
}