const URL_REPORTES = "../Consultas/obtenerReportes.php";

const tablaCartera = document.getElementById("tablaCarteraAsociados");
const tablaActividades = document.getElementById("tablaBalanceActividades");
const inputBuscar = document.getElementById("buscarAsociado");

let datosCartera = [];

const moneda = (valor) =>
  new Intl.NumberFormat("es-CO", {
    style: "currency",
    currency: "COP",
    maximumFractionDigits: 0,
  }).format(Number(valor) || 0);

const escapar = (texto) => {
  const div = document.createElement("div");
  div.textContent = texto ?? "";
  return div.innerHTML;
};

function obtenerEstadoCartera(item) {
  const creditos = Number(item.numCreditos) || 0;
  const saldo = Number(item.saldoPendiente) || 0;

  if (creditos === 0) {
    return { etiqueta: "Sin Créditos", clase: "bg-secondary" };
  }
  if (saldo <= 0) {
    return { etiqueta: "Al Día", clase: "bg-success" };
  }
  return { etiqueta: "Con Saldo Pendiente", clase: "bg-danger" };
}

function pintarKpis(kpis) {
  document.getElementById("kpiTotalPrestado").textContent = moneda(kpis.totalPrestado);
  document.getElementById("kpiTotalPagado").textContent = moneda(kpis.totalPagado);
  document.getElementById("kpiCarteraPendiente").textContent = moneda(kpis.carteraPendiente);
  document.getElementById("kpiRecaudoActividades").textContent = moneda(kpis.recaudoActividades);

  document.getElementById("resumenBalanceActividades").textContent = moneda(kpis.recaudoActividades);
  document.getElementById("resumenEstadoActividades").textContent =
    Number(kpis.recaudoActividades) > 0 ? "Registrado" : "Pendiente";
}

function pintarCartera(lista) {
  if (!Array.isArray(lista) || !lista.length) {
    tablaCartera.innerHTML =
      '<tr><td colspan="8" class="text-center text-muted">No hay asociados registrados.</td></tr>';
    return;
  }

  tablaCartera.innerHTML = lista
    .map((item) => {
      const numCreditos = Number(item.numCreditos) || 0;
      const totalPrestado = Number(item.totalPrestado) || 0;
      const totalPagado = Number(item.totalPagado) || 0;
      const saldoPendiente = Number(item.saldoPendiente) || 0;
      const estado = obtenerEstadoCartera(item);

      return `
        <tr>
          <td>${escapar(item.documento)}</td>
          <td>${escapar(item.asociado) || "—"}</td>
          <td>${escapar(item.telefono)}</td>
          <td class="text-center fw-semibold">${numCreditos}</td>
          <td>${moneda(totalPrestado)}</td>
          <td class="text-success fw-semibold">${moneda(totalPagado)}</td>
          <td class="fw-semibold">${moneda(saldoPendiente)}</td>
          <td><span class="badge ${estado.clase}">${estado.etiqueta}</span></td>
        </tr>
      `;
    })
    .join("");
}

function pintarActividades(lista) {
  if (!Array.isArray(lista) || !lista.length) {
    tablaActividades.innerHTML =
      '<tr><td colspan="8" class="text-center text-muted">No hay actividades registradas.</td></tr>';
    return;
  }

  tablaActividades.innerHTML = lista
    .map((act) => {
      const recaudado = Number(act.totalRecaudado) || 0;
      const participantes = Number(act.participantes) || 0;
      const mitadClub = recaudado * 0.5;
      const mitadDistribuida = recaudado * 0.5;
      const gananciaPorAsociado = participantes > 0 ? mitadDistribuida / participantes : 0;

      return `
        <tr>
          <td>${escapar(act.actividad)}</td>
          <td>${escapar(act.fecha)}</td>
          <td>${escapar(act.municipio)}</td>
          <td>${moneda(recaudado)}</td>
          <td class="text-center"><span class="badge bg-primary">${participantes}</span></td>
          <td class="text-success fw-semibold">${moneda(mitadClub)}</td>
          <td>${moneda(mitadDistribuida)}</td>
          <td>${moneda(gananciaPorAsociado)}</td>
        </tr>
      `;
    })
    .join("");
}

async function cargarReportes() {
  try {
    const resp = await fetch(`${URL_REPORTES}?_=${Date.now()}`);
    if (resp.status === 401) {
      window.location.href = "Login.html";
      return;
    }

    const texto = await resp.text();
    let data;
    try {
      data = JSON.parse(texto);
    } catch {
      const limpio = texto.replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim();
      throw new Error(`Respuesta no JSON (HTTP ${resp.status}): ${limpio.slice(0, 180)}`);
    }

    if (!resp.ok || !data.success) {
      throw new Error(data.mensaje || "Error al cargar los reportes");
    }

    pintarKpis(data.kpis || {});
    datosCartera = Array.isArray(data.carteraAsociados) ? data.carteraAsociados : [];
    pintarCartera(datosCartera);
    pintarActividades(data.actividades || []);
  } catch (error) {
    console.error(error);
    tablaCartera.innerHTML = `<tr><td colspan="8" class="text-center text-danger">${escapar(error.message)}</td></tr>`;
  }
}

inputBuscar?.addEventListener("input", () => {
  const filtro = inputBuscar.value.trim().toLowerCase();
  if (!filtro) {
    pintarCartera(datosCartera);
    return;
  }
  const filtrados = datosCartera.filter(
    (item) =>
      String(item.documento ?? "").toLowerCase().includes(filtro) ||
      String(item.asociado ?? "").toLowerCase().includes(filtro)
  );
  pintarCartera(filtrados);
});

document.getElementById("btnImprimir")?.addEventListener("click", () => {
  window.print();
});

cargarReportes();