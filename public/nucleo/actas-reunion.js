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
    crearLista(pantalla, {rondas, por_revisar: porRevisar = [], en_revision: enRevision = []}, busqueda, recargar) {
        const {piezas} = this;
        const partes = [];
        if (porRevisar.length && !busqueda) {
            partes.push(this.crearAviso(porRevisar));
        }
        if (enRevision.length && !busqueda) {
            partes.push(this.crearAviso(enRevision, "reuniones.actas_en_revision"));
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

    // Reuniones terminadas con el acta sin archivar: para quien las revisa o, con otro texto, para los demás (E-94).
    crearAviso(reuniones, texto = "reuniones.actas_por_revisar") {
        const {piezas} = this;
        const aviso = piezas.crear("div", "aviso-reunion aviso-por-revisar");
        aviso.appendChild(piezas.crear("strong", "", idioma.texto(texto)));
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

    // ---------- PDF ----------

    // E-78: abre el PDF directamente. tipo: «acta» (id del acta) o «puntos» (id de la reunión).
    enlacePdf(tipo, id, texto, clase, version = "") {
        const enlace = this.piezas.crear("a", "boton " + clase, texto);
        enlace.href = "api/reuniones.php?accion=" + (tipo === "acta" ? "acta" : "pdf_puntos") + "&id=" + id
            + (version ? "&version=" + version : "");
        enlace.target = "_blank";
        enlace.rel = "noopener";
        return enlace;
    }

    // La versión del comité, para quien ve la completa.
    enlaceComite(tipo, id) {
        return this.piezas.utilidades.tienePermiso("reuniones.ver_pedagogicos")
            ? [this.enlacePdf(tipo, id, idioma.texto("reuniones.version_comite"), "boton-cancelar", "comite")] : [];
    }

    // ---------- Puntos ----------

    tarjetaPuntos(reunion, recargar) {
        const {tarjeta, botones} = this.crearTarjeta(reunion, idioma.texto("reuniones.n_puntos", {n: reunion.puntos}));
        if (reunion.puntos) {
            botones.append(this.enlacePdf("puntos", reunion.id, idioma.texto("reuniones.ver_puntos"), "boton-crear"),
                ...this.enlaceComite("puntos", reunion.id));
        }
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
        botones.append(this.enlacePdf("acta", ultima.id, idioma.texto("reuniones.ver_acta"), "boton-crear"),
            ...this.enlaceComite("acta", ultima.id));
        if (reunion.corrigiendo) {
            tarjeta.insertBefore(piezas.crear("span", "etiqueta-punto", idioma.texto("reuniones.corrigiendo")), botones);
        } else if (this.puedeCorregir() && !reunion.contenido_borrado) {
            botones.appendChild(piezas.boton(idioma.texto("reuniones.corregir_acta"), "boton-cancelar", () => this.corregir(reunion, recargar)));
        }
        this.ponerBorrar(botones, reunion, recargar);
        if (anteriores.length) {
            const plegable = piezas.crear("details", "versiones-acta");
            plegable.appendChild(piezas.crear("summary", "", idioma.texto("reuniones.versiones_anteriores", {n: anteriores.length})));
            anteriores.forEach((version) => plegable.appendChild(this.enlacePdf("acta", version.id,
                idioma.texto("reuniones.version_n", {n: version.numero}) + " · " + cuando(version), "enlace-reunion")));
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
            acta && this.enlacePdf("acta", acta, idioma.texto("reuniones.ver_acta"), "boton-cancelar"),
            yo.puede_reabrir && piezas.boton(idioma.texto("reuniones.corregir_acta"), "boton-cancelar", () => this.corregir(reunion))
        ].filter(Boolean);
    }
}
