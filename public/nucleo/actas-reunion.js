// E-67: archivos de Puntos y Actas. Una lista por rondas con buscador, para el ordenador y el móvil.
// Usa las piezas de nucleo/reuniones.js.
class IngeriarActasReunion {
    static ESPERA_BUSCAR = 300;

    constructor(piezas) {
        this.piezas = piezas;
        this.datos = piezas.datos;
    }

    // pantalla: «puntos» o «actas». Pinta en la zona y devuelve cuándo está la primera lista.
    pintar(zona, pantalla) {
        const {piezas} = this;
        const buscador = piezas.entrada("search", {className: "buscador-tabla buscador-archivo", maxLength: 100,
            placeholder: idioma.texto("reuniones.buscar_" + pantalla)});
        buscador.setAttribute("aria-label", buscador.placeholder);
        const lista = piezas.crear("div", "archivo-reuniones");
        lista.setAttribute("aria-live", "polite");
        zona.append(buscador, lista);
        let turno = 0;
        const cargar = () => {
            const mio = ++turno;
            const texto = buscador.value.trim();
            // Lo que se ve se queda hasta que llega lo nuevo. Una respuesta atrasada no cuenta.
            return this.datos.cargarArchivo(pantalla, texto).then((datos) => {
                if (mio === turno) {
                    lista.replaceChildren(...this.crearLista(pantalla, datos, texto, cargar));
                }
            });
        };
        let espera = null;
        buscador.oninput = () => {
            clearTimeout(espera);
            espera = setTimeout(() => cargar().catch((error) => alert(error.message)), IngeriarActasReunion.ESPERA_BUSCAR);
        };
        return cargar();
    }

    // La última ronda, abierta; las demás, plegadas. Al buscar, todas abiertas.
    crearLista(pantalla, {rondas, por_revisar: porRevisar = []}, busqueda, recargar) {
        const {piezas} = this;
        const partes = [];
        if (porRevisar.length && !busqueda) {
            partes.push(this.crearAviso(porRevisar));
        }
        if (!rondas.length) {
            partes.push(piezas.crear("p", "sin-datos", idioma.texto(busqueda ? "reuniones.sin_resultados" : "reuniones.vacio_" + pantalla)));
        }
        rondas.forEach(({ronda, reuniones}, indice) => {
            const plegable = piezas.crear("details", "tabla-plegable plegable-facturas");
            plegable.open = indice === 0 || Boolean(busqueda);
            const rejilla = piezas.crear("div", "rejilla-archivo");
            rejilla.append(...reuniones.map((reunion) => pantalla === "puntos"
                ? this.tarjetaPuntos(reunion, recargar) : this.tarjetaActa(reunion, recargar)));
            plegable.append(piezas.crear("summary", "", idioma.texto("galeria.ronda", {inicio: ronda, fin: ronda + 1})), rejilla);
            partes.push(plegable);
        });
        return partes;
    }

    // Reuniones terminadas cuya acta hay que revisar, para quien las revisa.
    crearAviso(reuniones) {
        const {piezas} = this;
        const aviso = piezas.crear("div", "aviso-reunion aviso-por-revisar");
        aviso.appendChild(piezas.crear("strong", "", idioma.texto("reuniones.actas_por_revisar")));
        reuniones.forEach((reunion) => aviso.appendChild(piezas.boton(piezas.fechaCorta(reunion), "enlace-reunion",
            () => piezas.abrirReunion(reunion.id))));
        return aviso;
    }

    crearTarjeta(reunion, detalle) {
        const {piezas} = this;
        const tarjeta = piezas.crear("article", "tarjeta-archivo vista-superficie");
        tarjeta.append(piezas.crear("strong", "fecha-reunion", piezas.fechaReunion(reunion)),
            piezas.crear("span", "pie-punto", [reunion.lugar || idioma.texto("reuniones.sin_lugar"), detalle].join(" · ")));
        const botones = piezas.crear("div", "botones-reunion");
        tarjeta.appendChild(botones);
        return {tarjeta, botones};
    }

    // E-75: borrar la reunión entera, quien tiene el permiso.
    ponerBorrar(botones, reunion, recargar) {
        if (this.piezas.utilidades.tienePermiso("reuniones.borrar")) {
            botones.appendChild(this.piezas.boton(idioma.texto("reuniones.borrar_reunion"), "boton-borrar",
                () => this.piezas.borrarReunion(reunion, recargar)));
        }
    }

    // ---------- Hojas (E-77) ----------

    // Los puntos o el acta en una ventana, con el aspecto del PDF y un botón para descargarlo. Quien ve lo
    // pedagógico puede mirar también la versión del comité.
    verHoja(tipo, id, version = "") {
        const {piezas} = this;
        return this.datos.cargarHoja(tipo, id, version).then((hoja) => {
            const ventana = piezas.abrirVentana(hoja?.titulo || idioma.texto("reuniones.acta"), "div");
            const barra = piezas.crear("div", "barra-hoja");
            if (piezas.utilidades.tienePermiso("reuniones.ver_pedagogicos")) {
                barra.appendChild(piezas.crearSelector(idioma.texto("reuniones.version"), [
                    ["", idioma.texto("reuniones.version_monitores")], ["comite", idioma.texto("reuniones.version_comite")]
                ], version, (elegida) => elegida === version || this.verHoja(tipo, id, elegida)));
            }
            const descargar = piezas.crear("a", "boton boton-crear", idioma.texto("reuniones.descargar_pdf"));
            descargar.href = "api/reuniones.php?accion=" + (tipo === "acta" ? "acta" : "pdf_puntos") + "&id=" + id
                + (version ? "&version=" + version : "") + "&descargar=1";
            barra.appendChild(descargar);
            ventana.append(barra, hoja ? this.crearHoja(hoja) : piezas.crear("p", "sin-datos", idioma.texto("reuniones.solo_pdf")));
        }).catch((error) => alert(error.message));
    }

    // El mismo contenido, y en el mismo orden, que dibuja server/reuniones/ActaPdf.php.
    crearHoja({grupo, aviso, datos, tareas, apartados}) {
        const {piezas} = this;
        const hoja = piezas.crear("article", "hoja-reunion");
        const parrafo = (texto, clase = "explicacion-punto") => piezas.crear("p", clase, texto);
        hoja.appendChild(parrafo(grupo, "pie-punto"));
        if (aviso) {
            hoja.appendChild(parrafo(aviso, "aviso-hoja"));
        }
        const lista = piezas.crear("dl", "datos-hoja");
        datos.forEach(([nombre, valor]) => lista.append(piezas.crear("dt", "", nombre), piezas.crear("dd", "", valor)));
        hoja.appendChild(lista);
        const seccion = (nombre, partes) => {
            const bloque = piezas.crear("div", "apartado-hoja");
            bloque.append(piezas.crear("h3", "", nombre), ...partes);
            hoja.appendChild(bloque);
        };
        if (tareas.length) {
            seccion(idioma.texto("reuniones.pdf_tareas"), tareas.map(([texto, detalle, nota]) => {
                const tarea = piezas.crear("div", "punto-hoja");
                tarea.append(parrafo(texto), parrafo(detalle, "pie-punto"), ...(nota ? [parrafo(nota)] : []));
                return tarea;
            }));
        }
        apartados.forEach(([nombre, puntos]) => seccion(nombre, puntos.map(([titulo, detalle, bloques, pedagogico]) => {
            const punto = piezas.crear("div", "punto-hoja" + (pedagogico ? " hoja-pedagogico" : ""));
            punto.append(piezas.crear("h4", "", titulo), parrafo(detalle, "pie-punto"));
            bloques.forEach(([rotulo, texto]) => punto.append(
                ...(rotulo ? [piezas.crear("strong", "rotulo-hoja", rotulo)] : []), parrafo(texto)));
            return punto;
        })));
        if (!apartados.length) {
            hoja.appendChild(parrafo(idioma.texto("reuniones.sin_puntos"), "sin-datos"));
        }
        return hoja;
    }

    // ---------- Puntos ----------

    tarjetaPuntos(reunion, recargar) {
        const {tarjeta, botones} = this.crearTarjeta(reunion, idioma.texto("reuniones.n_puntos", {n: reunion.puntos}));
        const ver = this.piezas.boton(idioma.texto("reuniones.ver_puntos"), "boton-crear", () => this.verHoja("puntos", reunion.id));
        ver.disabled = !reunion.puntos;
        botones.appendChild(ver);
        if (reunion.estado === "abierta") {
            tarjeta.insertBefore(this.piezas.crear("span", "etiqueta-punto", idioma.texto("reuniones.sin_empezar")), botones);
        } else if (reunion.estado !== "en_curso") {
            this.ponerBorrar(botones, reunion, recargar);
        }
        return tarjeta;
    }

    // ---------- Actas ----------

    tarjetaActa(reunion, recargar) {
        const {piezas} = this;
        const [ultima, ...anteriores] = reunion.versiones;
        const cuando = (version) => idioma.texto("reuniones.archivada_por",
            {fecha: idioma.fechaHora(version.fecha, {day: "numeric", month: "short", year: "numeric"}), nombre: version.por});
        const {tarjeta, botones} = this.crearTarjeta(reunion, cuando(ultima));
        botones.appendChild(piezas.boton(idioma.texto("reuniones.ver_acta"), "boton-crear", () => this.verHoja("acta", ultima.id)));
        if (reunion.corrigiendo) {
            tarjeta.insertBefore(piezas.crear("span", "etiqueta-punto", idioma.texto("reuniones.corrigiendo")), botones);
        } else if (this.puedeCorregir() && !reunion.contenido_borrado) {
            botones.appendChild(piezas.boton(idioma.texto("reuniones.corregir_acta"), "boton-cancelar", () => this.corregir(reunion, recargar)));
        }
        this.ponerBorrar(botones, reunion, recargar);
        if (anteriores.length) {
            const plegable = piezas.crear("details", "versiones-acta");
            plegable.appendChild(piezas.crear("summary", "", idioma.texto("reuniones.versiones_anteriores", {n: anteriores.length})));
            anteriores.forEach((version) => plegable.appendChild(piezas.boton(
                idioma.texto("reuniones.version_n", {n: version.numero}) + " · " + cuando(version), "enlace-reunion",
                () => this.verHoja("acta", version.id))));
            tarjeta.appendChild(plegable);
        }
        return tarjeta;
    }

    puedeCorregir() {
        return ["reuniones.revisar_actas", "reuniones.ver_pedagogicos"].every((permiso) => this.piezas.utilidades.tienePermiso(permiso));
    }

    // Vuelve a dejarla por revisar y la abre.
    corregir(reunion, alFallar = () => {}) {
        if (!confirm(idioma.texto("reuniones.confirmar_corregir"))) {
            return;
        }
        this.datos.enviar("reabrir_acta", {id: reunion.id}).then(() => this.piezas.abrirReunion(reunion.id))
            .catch((error) => {
                alert(error.message);
                alFallar();
            });
    }

    // Lo escrito sin guardar se guarda antes: el acta archivada ya no se cambia.
    archivar(reunion) {
        if (!confirm(idioma.texto("reuniones.confirmar_archivar"))) {
            return;
        }
        this.datos.guardarTextos().then(() => {
            if (this.datos.textosPendientes().length) {
                alert(idioma.texto("reuniones.archivar_sin_guardar"));
                return null;
            }
            return this.piezas.enviarYSeguir("archivar_acta", {id: reunion.id});
        });
    }

    // Botones de la reunión que se está viendo, si ya ha terminado.
    botonesReunion(reunion) {
        const {yo, acta} = this.datos;
        const {piezas} = this;
        return [
            yo.puede_archivar && piezas.boton(idioma.texto("reuniones.archivar_acta"), "boton-crear", () => this.archivar(reunion)),
            acta && piezas.boton(idioma.texto("reuniones.ver_acta"), "boton-cancelar", () => this.verHoja("acta", acta)),
            yo.puede_reabrir && piezas.boton(idioma.texto("reuniones.corregir_acta"), "boton-cancelar", () => this.corregir(reunion))
        ].filter(Boolean);
    }
}
