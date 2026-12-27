// E-69: encuestas de un punto durante la reunión. Las lanza el encargado y vota quien participa. Usa las
// piezas de nucleo/reuniones.js, así que sirve igual para el ordenador y para el móvil.
class IngeriarEncuestasReunion {
    constructor(piezas) {
        this.piezas = piezas;
        this.datos = piezas.datos;
        // Lo marcado que no ha llegado al servidor: encuesta → opciones. Así no se pierde si la pantalla se pone al día.
        this.marcadas = new Map();
        this.enviando = new Set();
    }

    crearDePunto(punto) {
        if (!punto.encuestas?.length) {
            return null;
        }
        const {piezas} = this;
        const bloque = piezas.crear("div", "respuestas-punto");
        bloque.append(piezas.crear("h5", "nombre-apartado", idioma.texto("reuniones.encuestas")),
            ...punto.encuestas.map((encuesta) => this.crearEncuesta(encuesta)));
        // Si se estaba eligiendo con el teclado, se sigue en la misma opción.
        const {id} = document.activeElement;
        if (id.startsWith("encuesta-")) {
            queueMicrotask(() => bloque.querySelector("#" + id)?.focus({preventScroll: true}));
        }
        return bloque;
    }

    crearEncuesta(encuesta) {
        const {piezas} = this;
        const {yo} = this.datos;
        const enCurso = this.datos.enCurso() && !encuesta.cerrada;
        const puedeVotar = enCurso && yo.participa && !(encuesta.anonima && encuesta.he_votado);
        const ficha = piezas.crear("fieldset", "encuesta-reunion");
        ficha.append(piezas.crear("legend", "", encuesta.pregunta), piezas.crear("p", "pie-punto", [
            idioma.texto(encuesta.varias ? "reuniones.varias_opciones" : "reuniones.una_opcion"),
            idioma.texto(encuesta.anonima ? "reuniones.anonima" : "reuniones.con_nombres"),
            idioma.texto("reuniones.n_votantes", {n: encuesta.votantes}),
            encuesta.cerrada && idioma.texto("reuniones.cerrada")
        ].filter(Boolean).join(" · ")));
        const votadas = encuesta.opciones.filter((opcion) => opcion.propia).map((opcion) => opcion.id);
        const marcadas = this.marcadas.get(encuesta.id) || votadas;
        const elegidas = () => [...ficha.querySelectorAll("input:checked")].map((control) => Number(control.value));
        encuesta.opciones.forEach((opcion) => {
            const fila = piezas.crear("label", "opcion-encuesta");
            const texto = piezas.crear("span", "texto-opcion", opcion.texto);
            if (puedeVotar) {
                const control = piezas.entrada(encuesta.varias ? "checkbox" : "radio", {value: opcion.id,
                    id: "encuesta-" + opcion.id, name: "encuesta-" + encuesta.id, checked: marcadas.includes(opcion.id)});
                control.onchange = () => this.alMarcar(encuesta, elegidas(), control);
                fila.appendChild(control);
            }
            fila.appendChild(texto);
            if (opcion.votos !== null) {
                const barra = piezas.crear("span", "barra-encuesta");
                barra.style.setProperty("--parte", encuesta.votantes ? opcion.votos / encuesta.votantes : 0);
                fila.append(piezas.crear("strong", "votos-opcion", idioma.texto("reuniones.n_votos", {n: opcion.votos})), barra);
                if (opcion.nombres.length) {
                    fila.appendChild(piezas.crear("span", "pie-punto nombres-opcion", opcion.nombres.join(", ")));
                }
            }
            ficha.appendChild(fila);
        });
        if (encuesta.anonima && !encuesta.cerrada) {
            ficha.appendChild(piezas.crear("p", "pie-punto", idioma.texto(encuesta.he_votado
                ? "reuniones.ya_has_votado" : "reuniones.voto_no_se_cambia")));
        } else if (enCurso && !yo.participa) {
            ficha.appendChild(piezas.crear("p", "pie-punto", idioma.texto("reuniones.entra_para_votar")));
        }
        const botones = piezas.crear("div", "botones-reunion");
        if (puedeVotar && this.conBoton(encuesta)) {
            botones.appendChild(piezas.boton(idioma.texto("reuniones.votar"), "boton-crear", () => (elegidas().length
                ? this.votar(encuesta, elegidas()) : alert(idioma.texto("reuniones.elige_opcion")))));
        }
        if (this.datos.enCurso() && yo.encargado) {
            const {id, pregunta} = encuesta;
            if (!encuesta.cerrada) {
                botones.appendChild(piezas.boton(idioma.texto("reuniones.cerrar_encuesta"), "boton-cancelar", () =>
                    piezas.confirmarYEnviar(idioma.texto("reuniones.confirmar_cerrar_encuesta"), "cerrar_encuesta", {id}, () => piezas.alCambiar())));
            }
            botones.appendChild(piezas.botonIcono("borrar", idioma.texto("reuniones.borrar_a", {nombre: pregunta}), () =>
                piezas.confirmarYEnviar(idioma.texto("reuniones.confirmar_borrar_encuesta", {pregunta}), "borrar_encuesta", {id},
                    () => piezas.alCambiar())));
        }
        if (botones.childElementCount) {
            ficha.appendChild(botones);
        }
        return ficha;
    }

    // Se vota al marcar. Solo hace falta un botón si se eligen varias y el voto no se puede cambiar.
    conBoton(encuesta) {
        return encuesta.anonima && encuesta.varias;
    }

    alMarcar(encuesta, opciones, control) {
        if (this.conBoton(encuesta)) {
            this.marcadas.set(encuesta.id, opciones);
            return;
        }
        const {texto} = encuesta.opciones.find(({id}) => id === opciones[0]) || {};
        if (encuesta.anonima && !confirm(idioma.texto("reuniones.confirmar_voto", {opcion: texto}))) {
            control.checked = false;
            return;
        }
        this.votar(encuesta, opciones);
    }

    // De uno en uno: si se cambia mientras se envía, después va lo último.
    async votar({id}, opciones) {
        this.marcadas.set(id, opciones);
        if (this.enviando.has(id)) {
            return;
        }
        this.enviando.add(id);
        try {
            let enviadas;
            do {
                enviadas = this.marcadas.get(id);
                await this.datos.enviar("votar", {id, opciones: enviadas});
            } while (this.marcadas.get(id) !== enviadas);
        } catch (error) {
            alert(error.message);
        }
        this.marcadas.delete(id);
        this.enviando.delete(id);
        this.piezas.alCambiar();
    }

    abrirFormulario(punto) {
        const {piezas} = this;
        const formulario = piezas.abrirVentana(idioma.texto("reuniones.nueva_encuesta"));
        const pregunta = piezas.campo(formulario, idioma.texto("reuniones.pregunta"),
            piezas.entrada("text", {required: true, maxLength: 300}), "", true);
        const opciones = piezas.campo(formulario, idioma.texto("reuniones.opciones"),
            piezas.entrada("textarea", {rows: 4, required: true}), "", true);
        const varias = piezas.campo(formulario, idioma.texto("reuniones.permitir_varias"), piezas.entrada("checkbox"), false);
        const anonima = piezas.campo(formulario, idioma.texto("reuniones.es_anonima"), piezas.entrada("checkbox"), false);
        formulario.appendChild(piezas.crear("p", "ayuda-reuniones", idioma.texto("reuniones.ayuda_anonima")));
        piezas.alGuardar(formulario, () => this.datos.enviar("crear_encuesta", {
            punto: punto.id, reunion: this.datos.reunion.id, pregunta: pregunta.value,
            opciones: opciones.value.split("\n"), varias: varias.checked, anonima: anonima.checked
        }), () => {
            piezas.cerrarVentana();
            return piezas.alCambiar();
        });
        pregunta.focus();
    }
}
