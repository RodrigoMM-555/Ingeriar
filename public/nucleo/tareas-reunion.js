// E-66: tareas de las reuniones: las que hay que revisar, las de un punto y «Mis tareas» del inicio.
// Usa las piezas de nucleo/reuniones.js, así que sirve igual para el ordenador y para el móvil.
class IngeriarTareasReunion {
    constructor(piezas) {
        this.piezas = piezas;
        this.datos = piezas.datos;
        // Puntos de tareas ya hechas que se han abierto para comentarlas.
        this.desplegados = new Set();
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
    ponerEnlaces(textos, tarea) {
        const enlaces = this.piezas.crear("div", "enlaces-tarea");
        if (tarea.origen) {
            enlaces.appendChild(this.enlaceReunion(tarea.origen));
        }
        if (tarea.tiene_historial) {
            enlaces.appendChild(this.piezas.boton(idioma.texto("reuniones.historial"), "enlace-reunion", () => this.abrirHistorial(tarea)));
        }
        if (enlaces.childElementCount) {
            textos.appendChild(enlaces);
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
                    ...revision.textos.map((texto) => piezas.crear("p", "nota-tarea", texto))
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

    // ---------- Por revisar (E-81) ----------

    // Cada una es un punto como los demás, con «tarea». Las que ya venían hechas, aparte y al final.
    yaHecha({tarea}) {
        return Boolean(tarea.hecha_por) && (!tarea.revision || tarea.revision.resultado === "hecha");
    }

    // Una ya hecha de la que no se ha dicho nada sale plegada, para no alargar la reunión.
    plegada(punto) {
        return this.yaHecha(punto) && !this.desplegados.has(punto.id) && !punto.acta && !punto.conclusion
            && ![punto.respuestas, punto.adjuntos, punto.encuestas, punto.tareas].some((lista) => lista.length)
            && !["acta", "conclusion"].some((campo) => this.datos.hayTextoPendiente(punto, campo));
    }

    botonDesplegar(punto) {
        return this.piezas.boton(idioma.texto("reuniones.comentar"), "enlace-reunion", () => {
            this.desplegados.add(punto.id);
            this.piezas.pintarPuntos();
        });
    }

    // Debajo del título: para quién es, de dónde sale y cómo está.
    ponerDatos(textos, {tarea}) {
        const {piezas} = this;
        const {revision} = tarea;
        textos.querySelector(".pie-punto").prepend([this.para(tarea), idioma.texto("reuniones.tarea_de", {punto: tarea.punto.titulo}),
            !revision && !tarea.hecha_por && tarea.fecha && this.limite(tarea),
            tarea.hecha_por && idioma.texto("reuniones.hecha_por", {nombre: tarea.hecha_por})].filter(Boolean).join(" · "));
        const puede = this.datos.yo.puede_tareas;
        const linea = piezas.crear("div", "revision-tarea");
        if (puede) {
            linea.appendChild(piezas.crearSelector(idioma.texto("reuniones.como_esta"),
                ["hecha", "pendiente", "no_hace_falta"].map((valor) => [valor, idioma.texto("reuniones.tarea_" + valor)]),
                revision?.resultado, (valor, boton) => {
                    if (valor !== revision?.resultado) {
                        boton.disabled = true;
                        this.revisar(tarea, valor, null);
                    }
                }));
        } else if (revision) {
            linea.appendChild(this.resultado(tarea, revision.resultado));
        }
        if (revision?.resultado === "pendiente") {
            linea.appendChild(piezas.crear("span", "pie-punto", this.limite(revision)));
            if (puede) {
                linea.appendChild(piezas.boton(idioma.texto("reuniones.cambiar"), "enlace-reunion", () => this.ventanaPlazo(tarea)));
            }
        }
        if (linea.childElementCount) {
            textos.appendChild(linea);
        }
        // Las notas de antes de E-81.
        if (revision?.nota) {
            textos.appendChild(piezas.crear("p", "nota-tarea", revision.nota));
        }
        this.ponerEnlaces(textos, tarea);
    }

    revisar(tarea, resultado, fecha) {
        return this.piezas.enviarYSeguir("revisar_tarea", {id: tarea.id, reunion: this.datos.reunion.id, resultado, fecha});
    }

    // Cuándo se vuelve a ver una que sigue pendiente.
    ventanaPlazo(tarea) {
        const {piezas} = this;
        const formulario = piezas.abrirVentana(tarea.texto);
        const plazo = piezas.crear("div", "campo-ancho plazo-tarea");
        const fecha = this.camposPlazo(plazo, tarea.revision.fecha);
        formulario.appendChild(plazo);
        piezas.alGuardar(formulario, () => this.datos.enviar("revisar_tarea", {
            id: tarea.id, reunion: this.datos.reunion.id, resultado: "pendiente", fecha: fecha()
        }), () => this.terminar());
        plazo.querySelector("select").focus();
    }

    // «Editar» y «Borrar» de una tarea de un punto.
    botonesTarea(punto, tarea) {
        const {piezas} = this;
        return [
            piezas.botonIcono("editar", idioma.texto("reuniones.editar_a", {nombre: tarea.texto}),
                () => this.abrirFormulario(punto, tarea)),
            piezas.botonIcono("borrar", idioma.texto("reuniones.borrar_a", {nombre: tarea.texto}), () =>
                piezas.confirmarYEnviar(idioma.texto("reuniones.confirmar_borrar_tarea", {tarea: tarea.texto}),
                    "borrar_tarea", {id: tarea.id}, () => piezas.alCambiar()))
        ];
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
                this.ponerEnlaces(fila.firstElementChild, tarea);
            }
            bloque.appendChild(fila);
        });
        return bloque;
    }

    abrirFormulario(punto, tarea) {
        this.datos.destinatarios(punto.id).then((opciones) => this.formulario(punto, tarea, opciones))
            .catch((error) => alert(error.message));
    }

    formulario(punto, tarea, opciones) {
        const {piezas} = this;
        const formulario = piezas.abrirVentana(idioma.texto(tarea ? "reuniones.editar_tarea" : "reuniones.nueva_tarea"));
        if (punto.tarea) {
            formulario.appendChild(piezas.crear("p", "ayuda-reuniones", idioma.texto("reuniones.tarea_sigue_a", {tarea: punto.titulo})));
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
            id: tarea?.id, punto: punto.id, reunion: this.datos.reunion.id, texto: texto.value,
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
            this.ponerEnlaces(fila.firstElementChild, tarea);
            fila.appendChild(boton);
            lista.appendChild(fila);
        });
        return lista;
    }
}
