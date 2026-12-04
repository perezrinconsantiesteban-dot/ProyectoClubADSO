const formulario = document.getElementById("formPago");
const mensaje = document.getElementById("mensaje");
const tablaPagos = document.getElementById("tablaPagos");
const botonGuardar = document.getElementById("btnGuardar");
const botonCancelar = document.getElementById("btnCancelarEdicion");
const inputIdPago = document.getElementById("idPago");
const thAcciones = document.getElementById("thAcciones");

const URL_GUARDAR_PAGO = "../Consultas/registrarPago.php";
const URL_LISTAR_PAGOS = "../Consultas/obtenerPagos.php";
const URL_EDITAR_PAGO = "../Consultas/editarPago.php";
const URL_ELIMINAR_PAGO = "../Consultas/eliminarPago.php";

const HTML_BTN_GUARDAR = '<i class="bi bi-save"></i> Guardar Pago';
const HTML_BTN_ACTUALIZAR = '<i class="bi bi-check-circle"></i> Actualizar Pago';

let listaPagos = [];
let esAdmin = false;

function mostrarMensaje(texto, tipo) {
    mensaje.className = `alert alert-${tipo}`;
    mensaje.textContent = texto;
}

function formatoMoneda(valor) {
    return new Intl.NumberFormat("es-CO", {
        style: "currency",
        currency: "COP",
        maximumFractionDigits: 0
    }).format(Number(valor) || 0);
}

function formatoFecha(fechaStr) {
    if (!fechaStr) return "";
    const partes = String(fechaStr).slice(0, 10).split("-");
    if (partes.length === 3) return `${partes[2]}/${partes[1]}/${partes[0]}`;
    return fechaStr;
}

function aplicarPermisosVista() {
    if (thAcciones) {
        thAcciones.classList.toggle("d-none", !esAdmin);
    }
}

function renderizarPagos(lista) {
    aplicarPermisosVista();
    const cols = esAdmin ? 6 : 5;

    if (!Array.isArray(lista) || !lista.length) {
        tablaPagos.innerHTML = `
            <tr>
                <td colspan="${cols}" class="text-center text-secondary">
                    Los pagos registrados aparecerán aquí.
                </td>
            </tr>`;
        return;
    }

    tablaPagos.innerHTML = lista
        .map((pago) => {
            const celdaAcciones = esAdmin
                ? `
                <td class="text-center">
                    <button type="button" class="btn btn-outline-primary btn-sm me-1"
                            onclick="editarPago(${pago.idPago})">
                        <i class="bi bi-pencil"></i> Editar
                    </button>
                    <button type="button" class="btn btn-outline-danger btn-sm"
                            onclick="eliminarPago(${pago.idPago})">
                        <i class="bi bi-trash"></i> Eliminar
                    </button>
                </td>`
                : "";

            return `
            <tr>
                <td>${pago.asociado ?? ""}</td>
                <td>${pago.documento ?? ""}</td>
                <td>${formatoMoneda(pago.valorCuota)}</td>
                <td>${formatoFecha(pago.fechaPago)}</td>
                <td>${pago.idPrestamo}</td>
                ${celdaAcciones}
            </tr>`;
        })
        .join("");
}

async function cargarPagos() {
    try {
        const resp = await fetch(`${URL_LISTAR_PAGOS}?_=${Date.now()}`);
        if (resp.status === 401) {
            window.location.href = "Login.html";
            return;
        }
        const data = JSON.parse(await resp.text());
        if (resp.ok && data.success) {
            esAdmin = Boolean(data.esAdmin);
            listaPagos = data.pagos || [];
            renderizarPagos(listaPagos);
        }
    } catch (error) {
        console.error("Error cargando pagos:", error);
    }
}

function salirModoEdicion() {
    if (!esAdmin) return;
    inputIdPago.value = "";
    formulario.reset();
    botonGuardar.innerHTML = HTML_BTN_GUARDAR;
    botonCancelar.classList.add("d-none");
}

function editarPago(id) {
    if (!esAdmin) return;
    const pago = listaPagos.find((p) => Number(p.idPago) === Number(id));
    if (!pago) return;

    inputIdPago.value = pago.idPago;
    document.getElementById("valorCuota").value = pago.valorCuota;
    document.getElementById("fechaPago").value = String(pago.fechaPago).slice(0, 10);
    document.getElementById("idPrestamo").value = pago.idPrestamo;

    botonGuardar.innerHTML = HTML_BTN_ACTUALIZAR;
    botonCancelar.classList.remove("d-none");
    mostrarMensaje("Editando pago. Modifica los datos y presiona «Actualizar Pago».", "info");
    window.scrollTo({ top: 0, behavior: "smooth" });
}

async function eliminarPago(id) {
    if (!esAdmin) return;
    if (!confirm("¿Seguro que deseas eliminar este pago? Esta acción no se puede deshacer.")) return;

    try {
        const resp = await fetch(URL_ELIMINAR_PAGO, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ idPago: id })
        });
        if (resp.status === 401) {
            window.location.href = "Login.html";
            return;
        }
        const data = JSON.parse(await resp.text());
        if (!resp.ok || !data.success) throw new Error(data.mensaje || "No se pudo eliminar");

        mostrarMensaje(data.mensaje || "Pago eliminado", "warning");
        if (Number(inputIdPago.value) === Number(id)) salirModoEdicion();
        await cargarPagos();
    } catch (error) {
        mostrarMensaje(error.message, "danger");
    }
}

botonCancelar.addEventListener("click", () => {
    salirModoEdicion();
    mensaje.className = "d-none";
});

formulario.addEventListener("submit", async function (event) {
    event.preventDefault();

    const editando = inputIdPago.value !== "";
    if (editando && !esAdmin) return;

    const pago = {
        valorCuota: document.getElementById("valorCuota").value.trim(),
        fechaPago: document.getElementById("fechaPago").value.trim(),
        idPrestamo: document.getElementById("idPrestamo").value.trim()
    };
    if (editando) pago.idPago = inputIdPago.value;

    botonGuardar.disabled = true;
    botonGuardar.textContent = editando ? "Actualizando..." : "Guardando...";

    try {
        const respuesta = await fetch(editando ? URL_EDITAR_PAGO : URL_GUARDAR_PAGO, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify(pago)
        });

        if (respuesta.status === 401) {
            window.location.href = "Login.html";
            return;
        }

        const textoRespuesta = await respuesta.text();
        let resultado;
        try {
            resultado = JSON.parse(textoRespuesta);
        } catch {
            const limpio = textoRespuesta.replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim();
            throw new Error(`Respuesta no JSON (HTTP ${respuesta.status}): ${limpio.slice(0, 180) || "Ruta o archivo no encontrado"}`);
        }

        if (!respuesta.ok || !resultado.success) {
            throw new Error(resultado.mensaje || "No se pudo guardar el pago");
        }

        mostrarMensaje(resultado.mensaje || (editando ? "Pago actualizado" : "Pago registrado correctamente"), "success");
        if (editando) salirModoEdicion();
        else formulario.reset();
        await cargarPagos();
    } catch (error) {
        mostrarMensaje(error.message, "danger");
    } finally {
        botonGuardar.disabled = false;
        botonGuardar.innerHTML = inputIdPago.value !== "" ? HTML_BTN_ACTUALIZAR : HTML_BTN_GUARDAR;
    }
});

cargarPagos();