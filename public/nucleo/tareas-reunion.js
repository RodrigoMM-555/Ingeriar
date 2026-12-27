// E-66: tareas de las reuniones: las que hay que revisar, las de un punto y «Mis tareas» del inicio.
// Usa las piezas de nucleo/reuniones.js, así que sirve igual para el ordenador y para el móvil.
class IngeriarTareasReunion {
    constructor(piezas) {
        this.piezas = piezas;
        this.datos = piezas.datos;
    }

    // Una fecha sin hora («2027-01-14»).
    dia(fecha) {
        return idioma.fecha(new Date(fecha + "T00:00:00"), {weekday: "short", day: "numeric", month: "short"});
    }

    limite(tarea) {
        if (tarea.fecha) {
            return idioma.texto("reuniones.limite_fecha", {fecha: this.dia(tarea.fecha)});
        }
        return tarea.reunion
            ? idioma.texto("reuniones.limite_reunion", {fecha: this.piezas.fechaCorta({fecha: tarea.reunion})})
            : idioma.texto("reuniones.limite_proxima");
    }

    // Qué hay que hacer y, debajo, los detalles. Los que falten no salen.
    crearFila(tarea, detalles) {
        const fila = this.piezas.crear("article", "fila-tarea");
        const textos = this.piezas.crear("div", "textos-tarea");
        textos.append(this.piezas.crear("strong", "", tarea.texto),
            this.piezas.crear("span", "pie-punto", detalles.filter(Boolean).join(" · ")));
        fila.appendChild(textos);
        return fila;
    }

    // ---------- De dónde viene (E-80) ----------

    // El acta de una reunión en PDF o, si todavía no está archivada, la reunión.
    enlaceReunion(reunion) {
        const {piezas} = this;
        return reunion.acta
            ? piezas.actas.enlacePdf("acta", reunion.acta, idioma.texto("reuniones.ver_acta"), "enlace-reunion")
            : piezas.boton(idioma.texto("reuniones.abrir"), "enlace-reunion", () => {
                piezas.cerrarVentana();
                piezas.abrirReunion(reunion.reunion);
            });
    }

    // Debajo de una tarea: el acta de la que sale y, si ha pasado algo más con ella, su historial.
    ponerEnlaces(fila, tarea) {
        const enlaces = this.piezas.crear("div", "enlaces-tarea");
        if (tarea.origen) {
            enlaces.appendChild(this.enlaceReunion(tarea.origen));
        }
        if (tarea.tiene_historial) {
            enlaces.appendChild(this.piezas.boton(idioma.texto("reuniones.historial"), "enlace-reunion", () => this.abrirHistorial(tarea)));
        }
        if (enlaces.childElementCount) {
            fila.firstElementChild.appendChild(enlaces);
        }
    }

    abrirHistorial({id}) {
        const {piezas} = this;
        this.datos.historialTarea(id).then(({punto, tareas}) => {
            const ventana = piezas.abrirVentana(idioma.texto("reuniones.historial_tarea"), "div");
            ventana.appendChild(piezas.crear("p", "pie-punto", idioma.texto("reuniones.tarea_de", {punto})));
            const lista = piezas.crear("ol", "historial-tarea");
            const paso = (reunion, texto, detalles) => {
                const elemento = piezas.crear("li", "");
                const cuando = reunion ? idioma.texto("reuniones." + texto, {fecha: piezas.fechaCorta(reunion)})
                    : idioma.texto("reuniones.reunion_borrada");
                elemento.append(piezas.crear("span", "pie-punto", cuando), ...detalles.filter(Boolean));
                if (reunion) {
                    elemento.appendChild(this.enlaceReunion(reunion));
                }
                lista.appendChild(elemento);
            };
            tareas.forEach((tarea) => {
                const anterior = tareas.find((otra) => otra.id === tarea.anterior);
                paso(tarea.origen, "tarea_creada", [
                    piezas.crear("strong", "", tarea.texto), piezas.crear("span", "pie-punto", this.para(tarea)),
                    anterior && piezas.crear("span", "pie-punto", idioma.texto("reuniones.tarea_sigue_a", {tarea: anterior.texto}))
                ]);
                tarea.revisiones.forEach((revision) => paso(revision.reunion, "tarea_revisada_el", [
                    piezas.crear("span", "", tarea.texto), this.resultado(tarea, revision.resultado),
                    revision.nota && piezas.crear("span", "nota-tarea", revision.nota)
                ]));
            });
            ventana.appendChild(lista);
        }).catch((error) => alert(error.message));
    }

    para(tarea) {
        return idioma.texto("reuniones.tarea_para", {nombres: tarea.para.join(", ")});
    }

    resultado(tarea, valor) {
        const etiqueta = this.piezas.crear("span", "resultado-tarea", idioma.texto("reuniones.tarea_" + valor));
        etiqueta.dataset.resultado = valor;
        return etiqueta;
    }

    // ---------- Por revisar ----------

    // Lo primero de la reunión, si hay alguna.
    crearPorRevisar() {
        const {tareas} = this.datos;
        const partes = [this.piezas.crear("h3", "titulo-lista-puntos", idioma.texto("reuniones.tareas_por_revisar"))];
        // Las que ya venían hechas, aparte y al final: solo están para comentarlas.
        const hecha = (tarea) => Boolean(tarea.hecha_por) && (!tarea.revision || tarea.revision.resultado === "hecha");
        const grupo = (lista, titulo) => {
            const bloque = this.piezas.crear("div", "grupo-puntos");
            if (titulo) {
                bloque.appendChild(this.piezas.crear("h4", "nombre-apartado", idioma.texto(titulo)));
            }
            bloque.append(...lista.map((tarea) => this.crearFilaRevision(tarea)));
            return bloque;
        };
        const hechas = tareas.filter(hecha);
        const resto = tareas.filter((tarea) => !hecha(tarea));
        if (resto.length) {
            partes.push(grupo(resto));
        }
        if (hechas.length) {
            partes.push(grupo(hechas, "reuniones.ya_hechas"));
        }
        return partes;
    }

    crearFilaRevision(tarea) {
        const {revision} = tarea;
        const fila = this.crearFila(tarea, [this.para(tarea), idioma.texto("reuniones.tarea_de", {punto: tarea.punto.titulo}),
            !revision && !tarea.hecha_por && tarea.fecha && this.limite(tarea),
            tarea.hecha_por && idioma.texto("reuniones.hecha_por", {nombre: tarea.hecha_por})]);
        const textos = fila.firstElementChild;
        if (revision) {
            const linea = this.piezas.crear("span", "revision-tarea");
            linea.appendChild(this.resultado(tarea, revision.resultado));
            if (revision.fecha) {
                linea.append(" ", this.limite(revision));
            }
            if (revision.nota) {
                linea.append(" ", this.piezas.crear("span", "nota-tarea", revision.nota));
            }
            textos.appendChild(linea);
        }
        tarea.siguientes.forEach((siguiente) => textos.appendChild(this.crearSiguiente(tarea, siguiente)));
        this.ponerEnlaces(fila, tarea);
        if (this.datos.yo.puede_tareas) {
            // Juntos: si no caben al lado del texto, bajan los dos.
            const acciones = this.piezas.crear("div", "acciones-tarea");
            acciones.append(
                this.piezas.botonIcono("tarea", idioma.texto("reuniones.tarea_siguiente", {tarea: tarea.texto}),
                    () => this.abrirFormulario(tarea.punto, null, tarea)),
                this.piezas.boton(idioma.texto(revision ? "reuniones.cambiar" : "reuniones.revisar"),
                    "boton-cancelar", () => this.ventanaRevisar(tarea)));
            fila.appendChild(acciones);
        }
        return fila;
    }

    // Una tarea nueva puesta al revisar otra.
    crearSiguiente(tarea, siguiente) {
        const linea = this.piezas.crear("div", "tarea-siguiente");
        linea.appendChild(this.piezas.crear("span", "", [idioma.texto("reuniones.tarea_nueva_de", {tarea: siguiente.texto}),
            this.para(siguiente), this.limite(siguiente)].join(" · ")));
        if (siguiente.puede_editar) {
            const acciones = this.piezas.crear("div", "acciones-tarea");
            acciones.append(...this.botonesTarea(tarea.punto, siguiente, tarea));
            linea.appendChild(acciones);
        }
        return linea;
    }

    // anterior: la tarea de la que sale, si sale de una.
    botonesTarea(punto, tarea, anterior = null) {
        const {piezas} = this;
        return [
            piezas.botonIcono("editar", idioma.texto("reuniones.editar_a", {nombre: tarea.texto}),
                () => this.abrirFormulario(punto, tarea, anterior)),
            piezas.botonIcono("borrar", idioma.texto("reuniones.borrar_a", {nombre: tarea.texto}), () =>
                piezas.confirmarYEnviar(idioma.texto("reuniones.confirmar_borrar_tarea", {tarea: tarea.texto}),
                    "borrar_tarea", {id: tarea.id}, () => piezas.alCambiar()))
        ];
    }

    ventanaRevisar(tarea) {
        const {piezas} = this;
        const formulario = piezas.abrirVentana(idioma.texto("reuniones.revisar_tarea"));
        formulario.appendChild(this.crearFila(tarea, [this.para(tarea), idioma.texto("reuniones.tarea_de", {punto: tarea.punto.titulo})]));
        let resultado = tarea.revision?.resultado || (tarea.hecha_por ? "hecha" : null);
        const selector = piezas.crearSelector(idioma.texto("reuniones.como_esta"),
            ["hecha", "pendiente", "no_hace_falta"].map((valor) => [valor, idioma.texto("reuniones.tarea_" + valor)]),
            resultado, (valor, boton) => {
                resultado = valor;
                [...boton.parentElement.children].forEach((otro) => otro.setAttribute("aria-pressed", String(otro === boton)));
                ajustarPlazo();
            });
        formulario.appendChild(selector);
        const nota = piezas.campo(formulario, idioma.texto("reuniones.nota"),
            piezas.entrada("textarea", {rows: 3, maxLength: 1000}), tarea.revision?.nota, true);
        const plazo = piezas.crear("div", "campo-ancho plazo-tarea");
        const fecha = this.camposPlazo(plazo, tarea.revision?.fecha);
        formulario.appendChild(plazo);
        // Solo hace falta si sigue pendiente. Si no, su sitio queda vacío y nada se mueve.
        const ajustarPlazo = () => {
            plazo.classList.toggle("plazo-oculto", resultado !== "pendiente");
            plazo.querySelectorAll("select, input").forEach((control) => {
                control.disabled = resultado !== "pendiente";
            });
        };
        ajustarPlazo();
        piezas.alGuardar(formulario, () => this.datos.enviar("revisar_tarea", {
            id: tarea.id, reunion: this.datos.reunion.id, resultado, nota: nota.value, fecha: fecha()
        }), () => this.terminar());
        selector.querySelector("[aria-pressed=true], button").focus();
    }

    // «Para la próxima reunión» o un día. Devuelve cómo leer lo elegido (null = la próxima).
    camposPlazo(zona, valor) {
        const {piezas} = this;
        const cuando = piezas.campo(zona, idioma.texto("reuniones.para_cuando"), piezas.selector([
            ["", idioma.texto("reuniones.limite_proxima")], ["dia", idioma.texto("reuniones.un_dia")]
        ]), valor ? "dia" : "");
        const dia = piezas.campo(zona, idioma.texto("reuniones.dia"), piezas.entrada("date"), valor);
        // campo() los numera dentro de su zona: se llamarían igual que otros del formulario.
        [cuando, dia].forEach((control, indice) => {
            control.id = "tarea-plazo-" + indice;
            control.previousElementSibling.htmlFor = control.id;
        });
        const actualizar = () => {
            dia.required = cuando.value === "dia";
            // Se queda en su sitio, sin verse, para que la ventana no cambie de tamaño.
            dia.parentElement.classList.toggle("plazo-oculto", !dia.required);
        };
        cuando.onchange = actualizar;
        actualizar();
        return () => cuando.value ? dia.value : null;
    }

    terminar() {
        this.piezas.cerrarVentana();
        return this.piezas.alCambiar();
    }

    // ---------- Las de un punto ----------

    crearDePunto(punto) {
        if (!punto.tareas.length) {
            return null;
        }
        const {piezas} = this;
        const bloque = piezas.crear("div", "respuestas-punto");
        bloque.appendChild(piezas.crear("h5", "nombre-apartado", idioma.texto("reuniones.tareas")));
        punto.tareas.forEach((tarea) => {
            const fila = this.crearFila(tarea, [this.para(tarea), tarea.estado === "pendiente" ? this.limite(tarea)
                : tarea.hecha_por && idioma.texto("reuniones.hecha_por", {nombre: tarea.hecha_por})]);
            if (tarea.estado !== "pendiente") {
                fila.firstElementChild.appendChild(this.resultado(tarea, tarea.estado));
            }
            if (tarea.puede_editar) {
                fila.append(...this.botonesTarea(punto, tarea));
            }
            if (tarea.tiene_historial) {
                this.ponerEnlaces(fila, tarea);
            }
            bloque.appendChild(fila);
        });
        return bloque;
    }

    abrirFormulario(punto, tarea, anterior = null) {
        this.datos.destinatarios(punto.id).then((opciones) => this.formulario(punto, tarea, opciones, anterior))
            .catch((error) => alert(error.message));
    }

    formulario(punto, tarea, opciones, anterior) {
        const {piezas} = this;
        const formulario = piezas.abrirVentana(idioma.texto(tarea ? "reuniones.editar_tarea" : "reuniones.nueva_tarea"));
        if (anterior) {
            formulario.appendChild(piezas.crear("p", "ayuda-reuniones", idioma.texto("reuniones.tarea_sigue_a", {tarea: anterior.texto})));
        }
        const texto = piezas.campo(formulario, idioma.texto("reuniones.que_hacer"),
            piezas.entrada("textarea", {rows: 2, maxLength: 500, required: true}), tarea?.texto, true);
        const quien = piezas.crear("fieldset", "destinatarios-tarea campo-ancho");
        quien.appendChild(piezas.crear("legend", "", idioma.texto("reuniones.para_quien")));
        // E-75: los cargos del grupo, por comisiones, y al lado las personas.
        const lista = piezas.crear("div", "columnas-destinatarios");
        ["cargos", "personas"].forEach((tipo) => {
            const columna = piezas.crear("div", "columna-destinatarios");
            const caja = piezas.crear("div", "lista-destinatarios");
            columna.append(piezas.crear("h4", "nombre-apartado", idioma.texto("reuniones." + tipo)), caja);
            lista.appendChild(columna);
            let anterior = null;
            opciones[tipo].forEach(({id, nombre, comision, nadie}) => {
                const grupo = tipo === "cargos" ? comision || idioma.texto("reuniones.otros_cargos") : null;
                if (grupo !== anterior) {
                    caja.appendChild(piezas.crear("h5", "nombre-apartado", grupo));
                    anterior = grupo;
                }
                const opcion = piezas.crear("label", "opcion-destinatario");
                const casilla = piezas.entrada("checkbox", {value: id, name: tipo,
                    checked: Boolean(tarea?.[tipo].some((elegido) => String(elegido) === String(id)))});
                opcion.append(casilla, piezas.crear("span", "", nombre));
                if (nadie) {
                    opcion.appendChild(piezas.crear("span", "pie-punto", idioma.texto("reuniones.cargo_sin_nadie")));
                }
                caja.appendChild(opcion);
            });
        });
        quien.appendChild(lista);
        formulario.appendChild(quien);
        const plazo = piezas.crear("div", "campo-ancho plazo-tarea");
        const fecha = this.camposPlazo(plazo, tarea?.fecha);
        formulario.appendChild(plazo);
        const elegidos = (tipo) => [...lista.querySelectorAll(`[name=${tipo}]:checked`)].map((casilla) => casilla.value);
        piezas.alGuardar(formulario, () => this.datos.enviar("guardar_tarea", {
            id: tarea?.id, punto: punto.id, anterior: anterior?.id, reunion: this.datos.reunion.id, texto: texto.value,
            personas: elegidos("personas"), cargos: elegidos("cargos"), fecha: fecha()
        }), () => this.terminar());
        texto.focus();
    }

    // ---------- Mis tareas ----------

    // Las del inicio, cada una con su botón. Al marcarla se queda tachada, por si hay que deshacerlo.
    crearMias(tareas) {
        const lista = this.piezas.crear("div", "lista-mis-tareas");
        tareas.forEach((tarea) => {
            const fila = this.crearFila(tarea, [this.limite(tarea), idioma.texto("reuniones.tarea_de", {punto: tarea.punto.titulo})]);
            let hecha = false;
            const boton = this.piezas.boton("", "", () => {
                boton.disabled = true;
                this.datos.enviar("marcar_tarea", {id: tarea.id, hecha: !hecha})
                    .then(() => {
                        hecha = !hecha;
                        pintar();
                    })
                    .catch((error) => alert(error.message))
                    .finally(() => {
                        boton.disabled = false;
                    });
            });
            const pintar = () => {
                fila.classList.toggle("tarea-hecha", hecha);
                boton.className = "boton " + (hecha ? "boton-cancelar" : "boton-crear");
                boton.textContent = idioma.texto(hecha ? "reuniones.deshacer" : "reuniones.marcar_hecha");
            };
            pintar();
            this.ponerEnlaces(fila, tarea);
            fila.appendChild(boton);
            lista.appendChild(fila);
        });
        return lista;
    }
}
