// E-62 a E-64: pantallas de Reuniones. Las piezas (cabecera, lista de puntos, detalle y
// formularios) las usa también el móvil (movil/reuniones.js), que las coloca en sus pantallas.
// Los botones solo salen si se puede; el servidor lo vuelve a comprobar.
class IngeriarReuniones {
    // Claves de las entradas del menú, en su orden (las mismas que en superapi.php).
    static PANTALLAS = ["reunion", "puntos", "actas"];
    // Código del bloque del menú que manda el servidor a quien puede verlo.
    static GRUPO_MENU = "_reuniones";

    // alCambiar: qué hacer después de guardar o borrar (por defecto, volver a pintar la vista).
    constructor({utilidades, datos, contenedor, alCambiar = null}) {
        this.utilidades = utilidades;
        this.datos = datos;
        this.contenedor = contenedor;
        this.alCambiar = alCambiar || (() => this.cargar("reunion"));
        // Punto abierto a la derecha, en el ordenador.
        this.idPunto = null;
    }

    puedeGestionar() {
        return this.utilidades.tienePermiso("reuniones.gestionar");
    }

    cargar(pantalla) {
        if (pantalla === "reunion") {
            return this.datos.cargarReunion().then(() => this.render());
        }
        return this.datos.cargarArchivo(pantalla).then(() => {
            this.preparar(pantalla).appendChild(this.crear("p", "sin-datos", idioma.texto("reuniones.vacio_" + pantalla)));
        });
    }

    // Vacía la vista y pone el título. Devuelve la sección.
    preparar(pantalla) {
        const seccion = document.querySelector(this.contenedor);
        seccion.className = "vista vista-reuniones";
        seccion.replaceChildren(this.crear("h2", "", idioma.texto("menu." + pantalla)));
        return seccion;
    }

    // Ordenador: la lista a la izquierda y el punto abierto a la derecha.
    render() {
        const seccion = this.preparar("reunion");
        const columnas = this.crear("div", "columnas-reunion");
        const lista = this.crear("div", "lista-reunion");
        const detalle = this.crear("div", "detalle-reunion");
        const abrir = (id) => {
            this.idPunto = id;
            const punto = this.datos.punto(id);
            lista.querySelectorAll(".fila-punto").forEach((fila) =>
                fila.setAttribute("aria-pressed", String(fila.dataset.punto === String(id))));
            detalle.replaceChildren(punto
                ? this.crearDetalle(punto)
                : this.crear("p", "sin-datos", idioma.texto("reuniones.elige_punto")));
        };
        lista.append(...this.crearListas(abrir));
        columnas.appendChild(lista);
        if (this.datos.puntos.length || this.datos.espera.length) {
            columnas.appendChild(detalle);
        }
        seccion.append(this.crearCabecera(), columnas);
        abrir(this.idPunto);
    }

    // ---------- Piezas ----------

    crear(etiqueta, clase, texto) {
        const elemento = document.createElement(etiqueta);
        elemento.className = clase;
        if (texto !== undefined && texto !== null) {
            elemento.textContent = texto;
        }
        return elemento;
    }

    boton(texto, clase, accion) {
        const boton = this.crear("button", "boton " + clase, texto);
        boton.type = "button";
        boton.onclick = accion;
        return boton;
    }

    fechaReunion(reunion) {
        return idioma.fechaHora(reunion.fecha, {
            weekday: "long", day: "numeric", month: "long", hour: "2-digit", minute: "2-digit"
        });
    }

    fechaCorta(reunion) {
        return idioma.fechaHora(reunion.fecha, {day: "numeric", month: "short", hour: "2-digit", minute: "2-digit"});
    }

    // La reunión (o el aviso de que no hay), las acciones y las otras reuniones abiertas.
    crearCabecera() {
        const {reunion, otras} = this.datos;
        const cabecera = this.crear("div", "cabecera-reunion");
        const ficha = this.crear("div", "ficha-reunion vista-superficie");
        if (reunion) {
            const textos = this.crear("div", "textos-reunion");
            textos.append(
                this.crear("strong", "fecha-reunion", this.fechaReunion(reunion)),
                this.crear("span", "lugar-reunion", reunion.lugar || idioma.texto("reuniones.sin_lugar"))
            );
            ficha.appendChild(textos);
            if (this.puedeGestionar() && this.datos.abierta()) {
                const botones = this.crear("div", "botones-reunion");
                botones.append(
                    this.boton(idioma.texto("comun.editar"), "boton-editar", () => this.formularioReunion(reunion)),
                    this.boton(idioma.texto("reuniones.anular"), "boton-borrar", () => this.anular(reunion))
                );
                ficha.appendChild(botones);
            }
            ficha.appendChild(this.crearAsistencia(reunion));
        } else {
            ficha.appendChild(this.crear("p", "texto-sin-reunion", idioma.texto("reuniones.vacio_reunion")));
        }
        const acciones = this.crear("div", "botones-reunion");
        acciones.appendChild(this.boton(idioma.texto("reuniones.nuevo_punto"), "boton-crear", () => this.formularioPunto(null)));
        if (this.puedeGestionar()) {
            acciones.append(
                this.boton(idioma.texto("reuniones.crear_reunion"), reunion ? "boton-cancelar" : "boton-crear",
                    () => this.formularioReunion(null)),
                this.boton(idioma.texto("reuniones.apartados"), "boton-cancelar", () => this.ventanaApartados())
            );
        }
        cabecera.append(ficha, acciones);
        if (otras.length) {
            const grupo = this.crear("div", "botones-reunion otras-reuniones");
            grupo.appendChild(this.crear("span", "", idioma.texto("reuniones.otras")));
            otras.forEach((otra) => grupo.appendChild(this.boton(this.fechaCorta(otra), "boton-cancelar", () => {
                this.datos.idReunion = otra.id;
                this.idPunto = null;
                this.alCambiar();
            })));
            cabecera.appendChild(grupo);
        }
        return cabecera;
    }

    // Los puntos de la reunión por apartados y, si hay, los que están en espera.
    crearListas(alPulsar) {
        const partes = [];
        const {reunion, puntos, espera} = this.datos;
        if (reunion) {
            partes.push(this.crear("h3", "titulo-lista-puntos", idioma.texto("reuniones.puntos_reunion")));
            partes.push(...(puntos.length
                ? this.crearGrupos(puntos, alPulsar)
                : [this.crear("p", "sin-puntos", idioma.texto("reuniones.sin_puntos"))]));
        }
        if (espera.length || !reunion) {
            partes.push(this.crear("h3", "titulo-lista-puntos", idioma.texto("reuniones.en_espera")));
            partes.push(...(espera.length
                ? this.crearGrupos(espera, alPulsar)
                : [this.crear("p", "sin-puntos", idioma.texto("reuniones.sin_espera"))]));
        }
        return partes;
    }

    crearGrupos(puntos, alPulsar) {
        return IngeriarDatosReuniones.agrupar(puntos).map((grupo) => {
            const bloque = this.crear("div", "grupo-puntos");
            bloque.appendChild(this.crear("h4", "nombre-apartado", grupo.nombre || idioma.texto("reuniones.sin_apartado")));
            grupo.puntos.forEach((punto) => {
                const fila = this.crear("button", "fila-punto");
                fila.type = "button";
                fila.dataset.punto = punto.id;
                fila.appendChild(this.crear("strong", "", punto.titulo));
                const pie = this.crear("span", "pie-punto", punto.autor + (punto.respuestas.length
                    ? " · " + idioma.texto("reuniones.n_respuestas", {n: punto.respuestas.length}) : ""));
                if (punto.pedagogico) {
                    pie.append(" ", this.etiquetaPedagogico());
                }
                fila.appendChild(pie);
                fila.onclick = () => alPulsar(punto.id);
                bloque.appendChild(fila);
            });
            return bloque;
        });
    }

    etiquetaPedagogico() {
        return this.crear("span", "etiqueta-pedagogico", idioma.texto("reuniones.pedagogico"));
    }

    crearDetalle(punto) {
        const ficha = this.crear("article", "ficha-punto vista-superficie");
        ficha.appendChild(this.crear("h3", "titulo-punto", punto.titulo));
        const pie = this.crear("p", "pie-punto", idioma.texto("reuniones.punto_de", {
            autor: punto.autor,
            apartado: punto.apartado_nombre || idioma.texto("reuniones.sin_apartado")
        }));
        if (punto.pedagogico) {
            pie.append(" ", this.etiquetaPedagogico());
        }
        ficha.append(pie, this.crear("p", "explicacion-punto",
            punto.explicacion || idioma.texto("reuniones.sin_explicacion")));
        if (punto.puede_editar) {
            const botones = this.crear("div", "botones-reunion");
            botones.append(
                this.boton(idioma.texto("comun.editar"), "boton-editar", () => this.formularioPunto(punto)),
                this.boton(idioma.texto("comun.borrar"), "boton-borrar", () => this.borrarPunto(punto))
            );
            ficha.appendChild(botones);
        }
        ficha.appendChild(this.crearRespuestas(punto));
        return ficha;
    }

    // E-64: «¿Irás?» y quién ha avisado. Pulsar otra vez lo elegido lo quita.
    crearAsistencia(reunion) {
        const {asistencia} = this.datos;
        const bloque = this.crear("div", "asistencia-reunion");
        if (this.datos.abierta()) {
            const propia = asistencia.find((aviso) => aviso.propio)?.ira;
            const botones = this.crear("div", "botones-reunion");
            botones.appendChild(this.crear("span", "", idioma.texto("reuniones.iras")));
            [[true, "comun.si"], [false, "comun.no"]].forEach(([ira, texto]) => {
                const boton = this.boton(idioma.texto(texto), "boton-cancelar boton-asistencia-reunion", () => {
                    boton.disabled = true;
                    this.datos.enviar("avisar_asistencia", {id: reunion.id, ira: propia === ira ? null : ira})
                        .then(() => this.alCambiar())
                        .catch((error) => {
                            boton.disabled = false;
                            alert(error.message);
                        });
                });
                boton.setAttribute("aria-pressed", String(propia === ira));
                botones.appendChild(boton);
            });
            bloque.appendChild(botones);
        }
        [[true, "reuniones.van"], [false, "reuniones.no_van"]].forEach(([ira, texto]) => {
            const nombres = asistencia.filter((aviso) => aviso.ira === ira).map((aviso) => aviso.nombre);
            if (nombres.length) {
                bloque.appendChild(this.crear("p", "pie-punto", idioma.texto(texto, {n: nombres.length, nombres: nombres.join(", ")})));
            }
        });
        return bloque;
    }

    // E-64: las respuestas de los demás y la propia, que se cambia hasta que empieza la reunión.
    crearRespuestas(punto) {
        const bloque = this.crear("div", "respuestas-punto");
        bloque.appendChild(this.crear("h4", "nombre-apartado", idioma.texto("reuniones.respuestas")));
        const ajenas = punto.respuestas.filter((respuesta) => !punto.puede_responder || !respuesta.propia);
        ajenas.forEach((respuesta) => {
            const fila = this.crear("div", "respuesta-punto");
            fila.append(this.crear("strong", "", respuesta.nombre), this.crear("p", "explicacion-punto", respuesta.texto));
            bloque.appendChild(fila);
        });
        if (!ajenas.length) {
            bloque.appendChild(this.crear("p", "sin-puntos", idioma.texto("reuniones.sin_respuestas")));
        }
        if (punto.puede_responder) {
            const formulario = this.crear("form", "formulario-respuesta");
            const propia = punto.respuestas.find((respuesta) => respuesta.propia)?.texto || "";
            const etiqueta = this.crear("label", "nombre-apartado", idioma.texto("reuniones.tu_respuesta"));
            const texto = this.entrada("textarea", {rows: 3, maxLength: 2000, value: propia, id: "respuesta-propia"});
            etiqueta.htmlFor = texto.id;
            const guardar = this.crear("button", "boton boton-crear", idioma.texto("comun.guardar"));
            guardar.type = "submit";
            const botones = this.crear("div", "botones-reunion");
            const enviar = (valor) => {
                guardar.disabled = true;
                this.datos.enviar("responder_punto", {id: punto.id, texto: valor})
                    .then(() => this.alCambiar())
                    .catch((error) => {
                        guardar.disabled = false;
                        alert(error.message);
                    });
            };
            botones.appendChild(guardar);
            if (propia) {
                botones.appendChild(this.boton(idioma.texto("reuniones.quitar_respuesta"), "boton-cancelar", () => enviar("")));
            }
            // Sin cambios no hay nada que guardar.
            const actualizar = () => {
                guardar.disabled = texto.value.trim() === propia;
            };
            texto.oninput = actualizar;
            actualizar();
            formulario.append(etiqueta, texto, botones);
            formulario.onsubmit = (evento) => {
                evento.preventDefault();
                enviar(texto.value);
            };
            bloque.appendChild(formulario);
        }
        return bloque;
    }

    // ---------- Acciones ----------

    confirmarYEnviar(pregunta, accion, datos, despues) {
        if (!confirm(pregunta)) {
            return;
        }
        this.datos.enviar(accion, datos).then(despues).catch((error) => alert(error.message));
    }

    anular(reunion) {
        this.confirmarYEnviar(idioma.texto("reuniones.confirmar_anular", {fecha: this.fechaReunion(reunion)}),
            "anular_reunion", {id: reunion.id}, () => {
                this.datos.idReunion = null;
                return this.alCambiar();
            });
    }

    borrarPunto(punto) {
        this.confirmarYEnviar(idioma.texto("reuniones.confirmar_borrar_punto", {titulo: punto.titulo}),
            "borrar_punto", {id: punto.id}, () => (this.alBorrarPunto || this.alCambiar)());
    }

    // ---------- Formularios ----------

    // Ventana común de la aplicación. Devuelve el contenido, para rellenarlo.
    abrirVentana(titulo, etiqueta = "form") {
        const contenedor = document.querySelector("#contenedor-formulario");
        const cuerpo = this.crear(etiqueta, "formulario vista-superficie vista-formulario formulario-reuniones");
        contenedor.replaceChildren(this.utilidades.crearCabeceraModal(titulo), cuerpo);
        document.querySelector("#modal-formulario").hidden = false;
        document.body.classList.add("modal-abierto");
        return cuerpo;
    }

    cerrarVentana() {
        document.querySelector("#modal-formulario").hidden = true;
        document.querySelector("#contenedor-formulario").replaceChildren();
        document.body.classList.remove("modal-abierto");
    }

    // Añade un campo con su etiqueta y devuelve el control.
    campo(formulario, texto, control, valor, ancho = false) {
        const grupo = this.crear("div", "campo" + (ancho ? " campo-ancho" : ""));
        const etiqueta = this.crear("label", "", texto);
        control.id = "reuniones-campo-" + formulario.querySelectorAll(".campo").length;
        etiqueta.htmlFor = control.id;
        if (control.type === "checkbox") {
            control.checked = Boolean(valor);
        } else {
            control.value = valor ?? "";
        }
        grupo.append(etiqueta, control);
        formulario.appendChild(grupo);
        return control;
    }

    entrada(tipo, atributos = {}) {
        const control = document.createElement(tipo === "textarea" ? "textarea" : "input");
        if (tipo !== "textarea") {
            control.type = tipo;
        }
        return Object.assign(control, atributos);
    }

    // opciones: [[valor, texto], …]
    selector(opciones) {
        const control = document.createElement("select");
        control.append(...opciones.map(([valor, texto]) => new Option(texto, valor)));
        return control;
    }

    // Botones y envío. Mientras se guarda no se puede pulsar otra vez.
    alGuardar(formulario, enviar, despues, cancelar = () => this.cerrarVentana()) {
        const guardar = this.crear("button", "boton boton-crear", idioma.texto("comun.guardar"));
        guardar.type = "submit";
        const acciones = this.crear("div", "acciones-formulario");
        acciones.append(guardar, this.boton(idioma.texto("comun.cancelar"), "boton-cancelar", cancelar));
        formulario.appendChild(acciones);
        this.utilidades.avisoObligatorios(formulario);
        formulario.onsubmit = (evento) => {
            evento.preventDefault();
            guardar.disabled = true;
            enviar().then(despues).catch((error) => {
                guardar.disabled = false;
                alert(error.message);
            });
        };
    }

    formularioReunion(reunion) {
        const formulario = this.abrirVentana(idioma.texto(reunion ? "reuniones.editar_reunion" : "reuniones.crear_reunion"));
        const fecha = this.campo(formulario, idioma.texto("reuniones.fecha_hora"),
            this.entrada("datetime-local", {required: true}), reunion?.fecha.substring(0, 16).replace(" ", "T"));
        const lugar = this.campo(formulario, idioma.texto("reuniones.lugar"), this.entrada("text", {maxLength: 150}), reunion?.lugar);
        if (!reunion && this.datos.espera.length) {
            formulario.appendChild(this.crear("p", "ayuda-reuniones", idioma.texto("reuniones.entran_en_espera")));
        }
        this.alGuardar(formulario, () => this.datos.enviar("guardar_reunion", {
            id: reunion?.id, fecha: fecha.value, lugar: lugar.value
        }), ({id}) => {
            this.datos.idReunion = id;
            this.cerrarVentana();
            return this.alCambiar();
        });
        fecha.focus();
    }

    formularioPunto(punto) {
        const formulario = this.abrirVentana(idioma.texto(punto ? "reuniones.editar_punto" : "reuniones.nuevo_punto"));
        const titulo = this.campo(formulario, idioma.texto("reuniones.titulo_punto"),
            this.entrada("text", {required: true, maxLength: 150}), punto?.titulo, true);
        const explicacion = this.campo(formulario, idioma.texto("reuniones.explicacion"),
            this.entrada("textarea", {rows: 5, maxLength: 5000}), punto?.explicacion, true);
        const apartado = this.campo(formulario, idioma.texto("reuniones.apartado"), this.selector([
            ["", idioma.texto("reuniones.sin_apartado")],
            ...this.datos.apartados.map((opcion) => [opcion.id, opcion.nombre])
        ]), punto?.apartado);
        // Con alguna reunión creada se elige en cuál entra; si no, se queda en espera.
        const abiertas = this.datos.abiertas();
        const destino = abiertas.length ? this.campo(formulario, idioma.texto("reuniones.para"), this.selector([
            ...abiertas.map((reunion) => [reunion.id, this.fechaCorta(reunion)]),
            ["", idioma.texto("reuniones.dejar_en_espera")]
        ]), punto ? punto.reunion : (this.datos.abierta() ? this.datos.reunion : abiertas[0]).id) : null;
        const pedagogico = this.utilidades.tienePermiso("reuniones.ver_pedagogicos")
            ? this.campo(formulario, idioma.texto("reuniones.es_pedagogico"), this.entrada("checkbox"), punto?.pedagogico, true)
            : null;
        this.alGuardar(formulario, () => this.datos.enviar("guardar_punto", {
            id: punto?.id,
            titulo: titulo.value,
            explicacion: explicacion.value,
            apartado: apartado.value,
            reunion: destino?.value,
            pedagogico: Boolean(pedagogico?.checked)
        }), ({id}) => {
            this.idPunto = id;
            this.cerrarVentana();
            return this.alCambiar();
        });
        titulo.focus();
    }

    // Lista de apartados: crear, cambiar, ordenar los predeterminados y borrar. Cada cambio se
    // guarda solo; al cerrar la ventana la pantalla ya está al día.
    ventanaApartados() {
        const ventana = this.abrirVentana(idioma.texto("reuniones.apartados"), "div");
        const recargar = () => Promise.resolve(this.alCambiar()).then(() => this.datos.cargarReunion())
            .then(() => this.ventanaApartados());
        const enviar = (accion, datos) => this.datos.enviar(accion, datos).then(recargar)
            .catch((error) => alert(error.message));
        ventana.appendChild(this.crear("p", "ayuda-reuniones", idioma.texto("reuniones.apartados_ayuda")));
        const predeterminados = this.datos.predeterminados();
        const lista = this.crear("ul", "lista-apartados");
        this.datos.apartados.forEach((apartado) => {
            const fila = this.crear("li", "fila-apartado");
            const textos = this.crear("div", "textos-apartado");
            textos.appendChild(this.crear("strong", "", apartado.nombre));
            const comision = this.datos.comisiones.find((opcion) => opcion.codigo === apartado.comision)?.nombre;
            const detalle = [
                comision && idioma.texto("reuniones.de_comision", {nombre: comision}),
                apartado.reunion !== null && idioma.texto("reuniones.solo_esta")
            ].filter(Boolean).join(" · ");
            if (detalle) {
                textos.appendChild(this.crear("span", "pie-punto", detalle));
            }
            fila.appendChild(textos);
            const indice = predeterminados.indexOf(apartado);
            if (indice !== -1) {
                [["subir", -1], ["bajar", 1]].forEach(([icono, salto]) => {
                    const mover = iconos.ponerEn(this.boton("", "boton-cancelar boton-icono-reuniones", () => {
                        const ids = predeterminados.map((otro) => otro.id);
                        [ids[indice], ids[indice + salto]] = [ids[indice + salto], ids[indice]];
                        enviar("ordenar_apartados", {ids});
                    }), icono);
                    mover.setAttribute("aria-label", idioma.texto("configuracion." + icono, {nombre: apartado.nombre}));
                    mover.disabled = !predeterminados[indice + salto];
                    fila.appendChild(mover);
                });
            }
            if (apartado.reunion === null || this.datos.abierta()) {
                const editar = iconos.ponerEn(this.boton("", "boton-editar boton-icono-reuniones",
                    () => this.formularioApartado(apartado)), "editar");
                editar.setAttribute("aria-label", idioma.texto("reuniones.editar_a", {nombre: apartado.nombre}));
                const borrar = iconos.ponerEn(this.boton("", "boton-borrar boton-icono-reuniones", () =>
                    this.confirmarYEnviar(idioma.texto("reuniones.confirmar_borrar_apartado", {nombre: apartado.nombre}),
                        "borrar_apartado", {id: apartado.id}, recargar)), "cerrar");
                borrar.setAttribute("aria-label", idioma.texto("reuniones.borrar_a", {nombre: apartado.nombre}));
                fila.append(editar, borrar);
            }
            lista.appendChild(fila);
        });
        const acciones = this.crear("div", "acciones-formulario");
        acciones.append(
            this.boton(idioma.texto("reuniones.nuevo_apartado"), "boton-crear", () => this.formularioApartado(null)),
            this.boton(idioma.texto("comun.cerrar"), "boton-cancelar", () => this.cerrarVentana())
        );
        ventana.append(lista, acciones);
    }

    // Al terminar vuelve a la lista de apartados.
    formularioApartado(apartado) {
        const formulario = this.abrirVentana(idioma.texto(apartado ? "reuniones.editar_apartado" : "reuniones.nuevo_apartado"));
        const nombre = this.campo(formulario, idioma.texto("reuniones.nombre_apartado"),
            this.entrada("text", {required: true, maxLength: 100}), apartado?.nombre);
        const comisiones = this.datos.comisiones.map((comision) => [comision.codigo, comision.nombre]);
        // Una comisión desactivada no está en la lista: se mantiene hasta que se elija otra.
        if (apartado?.comision && !comisiones.some(([codigo]) => codigo === apartado.comision)) {
            comisiones.push([apartado.comision, apartado.comision]);
        }
        const comision = this.campo(formulario, idioma.texto("reuniones.comision"),
            this.selector([["", idioma.texto("configuracion.sin_comision")], ...comisiones]), apartado?.comision);
        const alcance = !apartado && this.datos.abierta()
            ? this.campo(formulario, idioma.texto("reuniones.donde_sale"), this.selector([
                ["", idioma.texto("reuniones.en_todas")],
                [this.datos.reunion.id, idioma.texto("reuniones.solo_en", {fecha: this.fechaCorta(this.datos.reunion)})]
            ]), "")
            : null;
        this.alGuardar(formulario, () => this.datos.enviar("guardar_apartado", {
            id: apartado?.id, nombre: nombre.value, comision: comision.value, reunion: alcance?.value
        }), () => Promise.resolve(this.alCambiar()).then(() => this.datos.cargarReunion())
            .then(() => this.ventanaApartados()), () => this.ventanaApartados());
        nombre.focus();
    }
}
