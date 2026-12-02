<?php
session_start();
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../Config/conexion.php";

try {
    if (!isset($_SESSION["documento"], $_SESSION["rol"])) {
        http_response_code(401);
        throw new Exception("Inicia sesión para gestionar participantes");
    }

    $conexion = (new Conexion())->conectar();
    $metodo = $_SERVER["REQUEST_METHOD"];

    // GET: listar asociados y participantes inscritos por actividad
    if ($metodo === "GET") {
        $asociados = $conexion->query(
            "SELECT idAsociado, documento,
                    TRIM(CONCAT(COALESCE(nombres, ''), ' ', COALESCE(apellidos, ''))) AS nombre
             FROM asociados
             ORDER BY nombre ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $participantes = $conexion->query(
            "SELECT aa.idParticipacion, aa.idactividad, aa.idAsociado,
                    a.documento,
                    TRIM(CONCAT(COALESCE(a.nombres, ''), ' ', COALESCE(a.apellidos, ''))) AS nombre
             FROM actividades_asociado aa
             INNER JOIN asociados a ON a.idAsociado = aa.idAsociado
             ORDER BY aa.idParticipacion DESC"
        )->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            "success"       => true,
            "asociados"     => $asociados,
            "participantes" => $participantes,
        ]);
        exit;
    }

    // POST: inscribir asociado a una actividad (aumenta participantes)
    if ($metodo === "POST") {
        $datos = json_decode(file_get_contents("php://input"), true);
        if (!is_array($datos)) {
            $datos = $_POST;
        }

        $idActividad = filter_var($datos["idactividad"] ?? null, FILTER_VALIDATE_INT);
        $idAsociado  = filter_var($datos["idAsociado"] ?? null, FILTER_VALIDATE_INT);

        if (!$idActividad || $idActividad <= 0 || !$idAsociado || $idAsociado <= 0) {
            http_response_code(400);
            throw new Exception("Selecciona una actividad y un asociado válidos");
        }

        // Verificar que exista la actividad
        $chkAct = $conexion->prepare("SELECT idactividad FROM actividades WHERE idactividad = :idact");
        $chkAct->execute([":idact" => $idActividad]);
        if (!$chkAct->fetchColumn()) {
            http_response_code(400);
            throw new Exception("La actividad seleccionada no existe");
        }

        // Verificar que exista el asociado
        $chkAsoc = $conexion->prepare("SELECT idAsociado FROM asociados WHERE idAsociado = :idasoc");
        $chkAsoc->execute([":idasoc" => $idAsociado]);
        if (!$chkAsoc->fetchColumn()) {
            http_response_code(400);
            throw new Exception("El asociado seleccionado no existe");
        }

        // Evitar duplicados en la misma actividad
        $chkDup = $conexion->prepare(
            "SELECT idParticipacion FROM actividades_asociado
             WHERE idactividad = :idact AND idAsociado = :idasoc"
        );
        $chkDup->execute([":idact" => $idActividad, ":idasoc" => $idAsociado]);
        if ($chkDup->fetchColumn()) {
            http_response_code(409);
            throw new Exception("Ese asociado ya está inscrito en esta actividad");
        }

        $stmt = $conexion->prepare(
            "INSERT INTO actividades_asociado (idAsociado, idactividad)
             VALUES (:idasoc, :idact)"
        );
        $stmt->execute([
            ":idasoc" => $idAsociado,
            ":idact"  => $idActividad,
        ]);

        http_response_code(201);
        echo json_encode([
            "success"         => true,
            "idParticipacion" => $conexion->lastInsertId(),
            "mensaje"         => "Participante inscrito correctamente",
        ]);
        exit;
    }

    // DELETE: quitar participante de una actividad (disminuye participantes)
    if ($metodo === "DELETE") {
        $idPart = filter_var($_GET["idParticipacion"] ?? null, FILTER_VALIDATE_INT);
        $idAct  = filter_var($_GET["idactividad"] ?? null, FILTER_VALIDATE_INT);
        $idAsoc = filter_var($_GET["idAsociado"] ?? null, FILTER_VALIDATE_INT);

        if ($idPart && $idPart > 0) {
            $stmt = $conexion->prepare("DELETE FROM actividades_asociado WHERE idParticipacion = :id");
            $stmt->execute([":id" => $idPart]);
        } elseif ($idAct && $idAct > 0 && $idAsoc && $idAsoc > 0) {
            $stmt = $conexion->prepare(
                "DELETE FROM actividades_asociado WHERE idactividad = :idact AND idAsociado = :idasoc"
            );
            $stmt->execute([
                ":idact"  => $idAct,
                ":idasoc" => $idAsoc,
            ]);
        } else {
            http_response_code(400);
            throw new Exception("Falta el identificador del participante a quitar");
        }

        echo json_encode([
            "success" => true,
            "mensaje" => "Participante eliminado de la actividad",
        ]);
        exit;
    }

    http_response_code(405);
    throw new Exception("Método no permitido");
} catch (Throwable $e) {
    if (http_response_code() === 200) {
        http_response_code(500);
    }
    echo json_encode([
        "success" => false,
        "mensaje" => $e->getMessage(),
    ]);
}