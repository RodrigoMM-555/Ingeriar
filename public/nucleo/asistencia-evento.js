// Vista de asistencia de un evento (E-22, parte 1): para monitores y administración. Se
// llega desde el botón «Asistencia» de un evento del calendario. Muestra el plazo para
// responder, la gráfica de asistencia del dashboard y una tabla con un educando por fila.
// Al pulsar una sección en la gráfica, la tabla se filtra a esa sección; la exportación
// (imprimir, HTML, CSV, JSON) se lleva lo que se ve.
class IngeriarAsistenciaEvento {
    constructor({utilidades, dashboard, exportacion, contenedor = "main > section", alVolver = null}) {
        this.utilidades = utilidades;
        this.dashboard = dashboard;
        this.exportacion = exportacion;
        this.contenedor = contenedor;
        this.alVolver = alVolver;
    }

    mostrar(eventoId) {
        return this.utilidades.obtenerJson(
            "api/superapi.php?ruta=asistencia_evento&evento=" + encodeURIComponent(eventoId)
        ).then((datos) => this.render(datos));
    }

    render(datos) {
        const seccion = document.querySelector(this.contenedor);
        seccion.className = "vista vista-asistencia-evento";
        seccion.replaceChildren();
        const evento = datos.evento;

        // Cabecera: volver, título, fechas y plazo, y exportación.
        const cabecera = document.createElement("div");
        cabecera.className = "cabecera-asistencia-evento";
        const volver = document.createElement("button");
        volver.type = "button";
        volver.className = "boton boton-cancelar no-exportar";
        volver.textContent = "← Volver al calendario";
        volver.onclick = () => this.alVolver && this.alVolver();
        cabecera.append(volver, this.crearControlesExportacion());
        seccion.appendChild(cabecera);

        const titulo = document.createElement("h2");
        titulo.textContent = "Asistencia: " + evento.nombre;
        seccion.appendChild(titulo);
        seccion.appendChild(this.crearDatosEvento(evento, datos.plazo));

        if (!datos.educandos.length) {
            const vacio = document.createElement("p");
            vacio.className = "sin-datos";
            vacio.textContent = "No hay educandos convocados a este evento.";
            seccion.appendChild(vacio);
            return;
        }

        const tabla = this.crearTabla(evento, datos.educandos);
        // Misma gráfica que el dashboard; al elegir una sección se filtra la tabla.
        const grafica = this.dashboard.crearGraficaAsistencia(datos, (codigo) => {
            this.filtrarTabla(tabla, evento, codigo);
        });
        const cuerpo = document.createElement("div");
        cuerpo.className = "cuerpo-asistencia-evento";
        cuerpo.append(grafica, tabla);
        seccion.appendChild(cuerpo);
    }

    // Selector de formato y botón, como en el dashboard y las tablas.
    crearControlesExportacion() {
        const controles = document.createElement("div");
        controles.className = "controles-exportacion";
        const formato = document.createElement("select");
        formato.className = "selector-exportacion";
        formato.setAttribute("aria-label", "Formato de exportación");
        [
            ["", "Exportar como..."],
            ["imprimir", "Imprimir"],
            ["html", "HTML"],
            ["csv", "CSV"],
            ["json", "JSON"]
        ].forEach(([valor, texto]) => {
            const opcion = document.createElement("option");
            opcion.value = valor;
            opcion.textContent = texto;
            formato.appendChild(opcion);
        });
        const boton = document.createElement("button");
        boton.type = "button";
        boton.className = "boton boton-exportar";
        boton.textContent = "Exportar";
        this.exportacion.conectarControles(formato, boton);
        controles.append(formato, boton);
        return controles;
    }

    // Fechas, lugar y plazo para responder y entregar la circular (E-18).
    crearDatosEvento(evento, plazo) {
        const lista = document.createElement("dl");
        lista.className = "datos-asistencia-evento vista-superficie";
        const datos = [
            ["Fecha", this.formatearFechaHora(evento.fecha_inicio) + " — " + this.formatearFechaHora(evento.fecha_fin)],
            ["Lugar", evento.lugar || "—"],
            ["Circular", evento.circular ? "Sí, hay que entregarla" : "No"],
            ["Fecha límite para responder" + (evento.circular ? " y entregar" : ""),
                this.formatearFechaHora(plazo.hasta) + (plazo.abierto ? "" : " (cerrado)")]
        ];
        if (plazo.desde) {
            datos.splice(3, 0, ["Se puede responder desde", this.formatearFechaHora(plazo.desde)]);
        }
        datos.forEach(([termino, valor]) => {
            const dt = document.createElement("dt");
            dt.textContent = termino;
            const dd = document.createElement("dd");
            dd.textContent = valor;
            lista.append(dt, dd);
        });
        return lista;
    }

    crearTabla(evento, educandos) {
        const tabla = document.createElement("table");
        tabla.className = "tabla-asistencia-evento vista-superficie";
        // Nombre de la tabla para el lector de pantalla y para el título al exportar.
        tabla.setAttribute("aria-label", "Asistencia: " + evento.nombre);
        const columnas = ["Nombre", "Apellidos", "Sección", "Asistencia"];
        if (evento.circular) {
            columnas.push("Circular");
        }
        const cabecera = tabla.createTHead().insertRow();
        columnas.forEach((texto) => {
            const th = document.createElement("th");
            th.scope = "col";
            th.textContent = texto;
            cabecera.appendChild(th);
        });
        const cuerpo = tabla.createTBody();
        const textoAsistencia = {si: "Sí", no: "No", pendiente: "Sin responder"};
        // Por sección (orden del catálogo) y, dentro, por apellidos (ya vienen así).
        const orden = this.dashboard.ordenarSecciones([...new Set(educandos.map((fila) => fila.seccion))]);
        [...educandos]
            .sort((a, b) => orden.indexOf(a.seccion) - orden.indexOf(b.seccion))
            .forEach((educando) => {
                const fila = cuerpo.insertRow();
                fila.dataset.seccion = educando.seccion;
                fila.className = "fila-seccion-" + educando.seccion;
                const valores = [
                    educando.nombre,
                    educando.apellidos,
                    educando.seccion === "sin_seccion" ? "Sin sección" : this.dashboard.nombreSeccion(educando.seccion),
                    textoAsistencia[educando.asistencia] || educando.asistencia
                ];
                if (evento.circular) {
                    // Solo se pide a quien asiste; al resto, «—».
                    valores.push(educando.circular_entregada === null
                        ? "—"
                        : (educando.circular_entregada ? "Entregada" : "Falta"));
                }
                valores.forEach((valor, indice) => {
                    const celda = fila.insertCell();
                    celda.textContent = valor;
                    if (indice === 3) {
                        celda.className = "estado-asistencia-" + educando.asistencia;
                    }
                    if (indice === 4) {
                        celda.className = educando.circular_entregada === false ? "circular-falta" : "";
                    }
                });
            });
        return tabla;
    }

    // Muestra solo las filas de una sección (o todas con null). Las filas ocultas no se
    // exportan; el título exportado indica la sección.
    filtrarTabla(tabla, evento, codigo) {
        tabla.tBodies[0].querySelectorAll("tr").forEach((fila) => {
            fila.style.display = codigo === null || fila.dataset.seccion === codigo ? "" : "none";
        });
        tabla.setAttribute("aria-label", "Asistencia: " + evento.nombre + (codigo === null
            ? ""
            : " · " + (codigo === "sin_seccion" ? "Sin sección" : this.dashboard.nombreSeccion(codigo))));
    }

    formatearFechaHora(valor) {
        if (!valor) {
            return "—";
        }
        const fecha = new Date(String(valor).replace(" ", "T"));
        return fecha.toLocaleDateString("es-ES", {day: "2-digit", month: "2-digit", year: "numeric"}) +
            " a las " + fecha.toLocaleTimeString("es-ES", {hour: "2-digit", minute: "2-digit"});
    }
}
