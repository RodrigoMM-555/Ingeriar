class IngeriarFormulario {
    constructor({
        contenedor = "#contenedor-formulario",
        modal = "#modal-formulario",
        utilidades,
        alGuardar
    }) {
        this.contenedor = typeof contenedor === "string"
            ? document.querySelector(contenedor)
            : contenedor;
        this.modal = typeof modal === "string"
            ? document.querySelector(modal)
            : modal;
        this.utilidades = utilidades;
        this.alGuardar = alGuardar;
        this.tabla = "";
        this.clavePrimaria = "id";
        this.formulario = null;
        this.ultimoElementoActivo = null;
        this.controlEducandos = null;
        this.controlSecciones = null;
        // E-73: {puede(), abrir(dia)} para crear una reunión de kraal desde un evento nuevo (codigo.js).
        this.reunion = null;

        this.modal.querySelector(".modal-cerrar")
            .addEventListener("click", () => this.cerrar());
        this.modal.querySelector(".modal-fondo")
            .addEventListener("click", () => this.cerrar());
        document.addEventListener("keydown", (evento) => {
            if (evento.key === "Escape" && !this.modal.hidden) {
                this.cerrar();
            }
        });
    }

    // fecha (E-39): día con el que empieza un evento nuevo (el día marcado en el calendario).
    mostrar(registro = null, clavePrimaria = "id", {fecha = null} = {}) {
        this.modal.classList.remove("modal-asistencia");
        this.tabla = tablaActual;
        this.clavePrimaria = clavePrimaria || "id";
        this.ultimoElementoActivo = document.activeElement;
        this.controlEducandos = null;
        this.controlSecciones = null;
        this.controlRoles = null;
        return this.obtenerColumnas().then((columnas) => {
            const columnasEditables = columnas.filter(
                (columna) => columna.pk === 0 &&
                    !(this.tabla === "eventos" &&
                        columna.name === "seccion") &&
                    // E-100: la baja se da y se quita con sus botones.
                    !(this.tabla === "educandos" &&
                        columna.name === "fecha_baja")
            );
            this.contenedor.innerHTML = "";
            // Título propio por tabla («Nuevo educando», «Nueva factura»): el nombre de la tabla
            // va en plural y cada idioma concuerda el género a su manera. Si una tabla no lo
            // tiene, se usa el general con el nombre de la tabla.
            const accion = registro === null ? "nuevo" : "editar";
            this.contenedor.appendChild(this.utilidades.crearCabeceraModal(idioma.textoOpcional(
                "formulario." + accion + "_" + this.tabla,
                idioma.texto("formulario." + accion, {tabla: this.utilidades.nombreTabla(this.tabla)})
            )));

            this.formulario = document.createElement("form");
            this.formulario.className =
                "formulario vista-superficie vista-formulario";
            const controlEducandos = this.tabla === "usuarios"
                ? this.crearControlEducandos(registro)
                : Promise.resolve(null);
            const controlRoles = this.tabla === "usuarios"
                ? this.crearControlRoles(registro)
                : Promise.resolve(null);
            const controlSecciones = this.tabla === "eventos"
                ? this.crearControlSecciones(registro)
                : Promise.resolve(null);
            let acciones = document.createElement("div");
            acciones.className = "acciones-formulario";
            let guardar = document.createElement("button");
            guardar.type = "submit";
            guardar.textContent = idioma.texto("comun.guardar");
            guardar.className = "boton boton-crear";
            let cancelar = document.createElement("button");
            cancelar.type = "button";
            cancelar.textContent = idioma.texto("comun.cancelar");
            cancelar.className = "boton boton-cancelar";
            cancelar.onclick = () => this.cerrar();
            acciones.append(guardar, cancelar);
            if (this.tabla === "educandos" && registro?.fecha_baja) {
                const baja = document.createElement("p");
                baja.className = "aviso-baja-formulario";
                baja.textContent = idioma.texto("tabla.dado_de_baja", {fecha: idioma.fecha(registro.fecha_baja)});
                this.formulario.appendChild(baja);
                if (this.utilidades.puedeEnTabla("educandos", "escritura")) {
                    const reactivar = document.createElement("button");
                    reactivar.type = "button";
                    reactivar.className = "boton boton-editar boton-pie-derecha";
                    reactivar.textContent = idioma.texto("formulario.reactivar");
                    reactivar.onclick = () => this.reactivar(registro);
                    acciones.appendChild(reactivar);
                }
            }
            // E-39: al editar, el botón de borrar (o de dar de baja) va aquí, a la derecha.
            const quitar = registro === null ? null : this.crearBotonQuitar(registro);
            if (quitar) {
                acciones.appendChild(quitar);
            }

            return Promise.all([
                ...columnasEditables.map((columna) =>
                    this.crearControl(columna, registro)
                ),
                controlRoles,
                controlEducandos,
                controlSecciones
            ]).then((controles) => {
                controles.forEach((control) =>
                    control && this.formulario.appendChild(control)
                );
                this.formulario.appendChild(acciones);
                if (this.tabla === "eventos") {
                    this.configurarEvento(registro, fecha);
                    if (registro === null) {
                        this.ofrecerReunion(fecha);
                    }
                }
                this.formulario.onsubmit = (evento) =>
                    this.guardar(evento, columnasEditables, registro);
                this.utilidades.avisoObligatorios(this.formulario);
                this.contenedor.appendChild(this.formulario);
                this.modal.hidden = false;
                document.body.classList.add("modal-abierto");
                guardar.focus();
            });
        });
    }

    // E-73: «Reunión de kraal» sale entre los tipos de evento, pero no lo es: al elegirla se cambia
    // al formulario de las reuniones. Así no la ven las familias y tiene sus puntos.
    ofrecerReunion(fecha) {
        const tipo = this.formulario.elements.tipo;
        if (!tipo || !this.reunion?.puede()) {
            return;
        }
        const opcion = new Option(idioma.texto("reuniones.de_kraal"), "_reunion");
        tipo.add(opcion);
        tipo.addEventListener("change", () => {
            if (opcion.selected) {
                this.reunion.abrir(this.formulario.elements.fecha_inicio?.value.substring(0, 10) || fecha);
            }
        });
    }

    // Botón de la derecha del pie al editar (E-39), o null si no toca:
    // - educandos activos: «Dar de baja». El servidor pone la fecha de baja de hoy en la ruta
    //   borrar (E-38);
    // - educandos de baja: «Borrar definitivamente», solo para el administrador (E-86);
    // - el resto: «Borrar», con el permiso de borrado de la tabla. El servidor lo comprueba siempre.
    crearBotonQuitar(registro) {
        const boton = document.createElement("button");
        boton.type = "button";
        boton.className = "boton boton-borrar boton-pie-derecha";
        if (this.tabla === "educandos") {
            if (this.borradoEducando?.puede(registro)) {
                boton.textContent = idioma.texto("borrar_educando.boton");
                boton.onclick = () => this.borradoEducando.abrir(registro);
                return boton;
            }
            if (registro.fecha_baja || !this.utilidades.puedeEnTabla("educandos", "escritura")) {
                return null;
            }
            boton.textContent = idioma.texto("formulario.dar_de_baja");
            boton.onclick = () => this.darDeBaja(registro);
            return boton;
        }
        if (!this.utilidades.puedeEnTabla(this.tabla, "borrado")) {
            return null;
        }
        boton.textContent = idioma.texto("comun.borrar");
        boton.onclick = () => this.borrar(registro);
        return boton;
    }

    // E-38: solo cambia la fecha de baja; lo demás que se haya escrito no se guarda.
    darDeBaja(registro) {
        return this.enviarBorrado(registro, idioma.texto("formulario.confirmar_baja", {
            nombre: registro.nombre + " " + registro.apellidos
        }));
    }

    // E-100: como la baja, solo cambia eso; lo demás que se haya escrito no se guarda.
    reactivar(registro) {
        return this.enviarBorrado(registro, idioma.texto("formulario.confirmar_reactivar", {
            nombre: registro.nombre + " " + registro.apellidos
        }), "reactivar_educando");
    }

    borrar(registro) {
        if (this.tabla === "eventos") {
            return this.borrarEvento(registro);
        }
        return this.enviarBorrado(registro, idioma.textoOpcional(
            "formulario.confirmar_borrar_" + this.tabla,
            idioma.texto("formulario.confirmar_borrar")
        ));
    }

    // E-93: antes de borrar un evento se dice qué respuestas y documentos se pierden con él.
    borrarEvento(registro) {
        return this.utilidades.obtenerJson("api/superapi.php?ruta=contenido_evento&id=" + encodeURIComponent(registro.id))
            .then((contenido) => {
                const partes = ["respuestas", "circulares", "ausencias"]
                    .filter((clave) => contenido[clave] > 0)
                    .map((clave) => "· " + idioma.texto("formulario.borrar_evento_" + clave, {n: contenido[clave]}));
                const pregunta = idioma.texto("formulario.confirmar_borrar_eventos");
                return this.enviarBorrado(registro, partes.length
                    ? [pregunta, "", idioma.texto("formulario.borrar_evento_aviso"), ...partes].join("\n")
                    : pregunta);
            })
            .catch((error) => alert(error.message));
    }

    enviarBorrado(registro, pregunta, ruta = "borrar") {
        if (!confirm(pregunta)) {
            return Promise.resolve();
        }
        const datos = new FormData();
        datos.append("tabla", this.tabla);
        datos.append("id", registro[this.clavePrimaria]);
        datos.append("primaryKey", this.clavePrimaria);
        return this.utilidades.enviarFormulario("api/superapi.php?ruta=" + ruta, datos)
            .then(() => Promise.resolve(this.alGuardar()))
            .then(() => this.cerrar())
            .catch((error) => alert(error.message));
    }

    // Formulario de eventos (E-18): el plazo de respuesta vacío usa el de su tipo (se indica
    // en el campo) y, al crear, se propone el horario del tipo.
    configurarEvento(registro, fecha = null) {
        let tipos = [];
        try {
            tipos = JSON.parse(document.documentElement.dataset.tiposEvento || "[]");
        } catch (error) {
            tipos = [];
        }
        const campos = this.formulario.elements;
        const tipo = campos.tipo;
        const inicio = campos.fecha_inicio;
        const fin = campos.fecha_fin;
        const apertura = campos.apertura_dias;
        const cierre = campos.cierre_horas;
        if (!tipo) {
            return;
        }
        const tipoActual = () => tipos.find((elemento) => elemento.codigo === tipo.value) || {};
        const actualizarPlazos = () => {
            const datos = tipoActual();
            if (apertura) {
                apertura.min = "0";
                apertura.placeholder = idioma.texto("formulario.segun_tipo", {
                    valor: datos.apertura_dias == null
                        ? idioma.texto("formulario.siempre_abierto")
                        : idioma.texto("formulario.dias_antes", {n: datos.apertura_dias})
                });
            }
            if (cierre) {
                cierre.min = "0";
                cierre.placeholder = idioma.texto("formulario.segun_tipo", {
                    valor: datos.cierre_horas == null
                        ? idioma.texto("formulario.hasta_que_termina")
                        : idioma.texto("formulario.horas_antes", {n: datos.cierre_horas})
                });
            }
        };
        // Horario: al crear, el inicio toma la hora del tipo y el fin el mismo día a su hora,
        // mientras no se haya cambiado el fin a mano.
        let finAutomatico = registro === null;
        if (fin) {
            fin.addEventListener("input", () => {
                finAutomatico = false;
            });
        }
        const aplicarHorario = (cambiarInicio) => {
            const datos = tipoActual();
            if (registro !== null || !inicio || !inicio.value) {
                return;
            }
            const dia = inicio.value.substring(0, 10);
            if (cambiarInicio && datos.hora_inicio) {
                inicio.value = dia + "T" + datos.hora_inicio;
            }
            if (fin && finAutomatico && datos.hora_fin) {
                fin.value = dia + "T" + datos.hora_fin;
            }
        };
        // E-39: un evento nuevo desde un día marcado empieza y acaba ese día, a la hora del tipo
        // si ya hay uno elegido; al elegir el tipo después, se aplica su horario como siempre.
        if (registro === null && fecha && inicio) {
            const datos = tipoActual();
            inicio.value = fecha + "T" + (datos.hora_inicio || "00:00");
            if (fin) {
                fin.value = fecha + "T" + (datos.hora_fin || "00:00");
            }
        }
        tipo.addEventListener("change", () => {
            actualizarPlazos();
            aplicarHorario(true);
        });
        if (inicio) {
            inicio.addEventListener("change", () => aplicarHorario(false));
        }
        actualizarPlazos();
    }

    cerrar() {
        // E-84: la ventana puede pedir confirmación (alta con ficha a medias).
        if (this.antesDeCerrar && !this.antesDeCerrar()) {
            return;
        }
        this.antesDeCerrar = null;
        this.modal.classList.remove("modal-alta-ficha");
        this.modal.hidden = true;
        this.contenedor.replaceChildren();
        document.body.classList.remove("modal-abierto");
        if (this.ultimoElementoActivo instanceof HTMLElement) {
            this.ultimoElementoActivo.focus();
        }
        this.ultimoElementoActivo = null;
        // Aviso de un solo uso para quien abrió la ventana (p. ej., el dashboard, E-27).
        if (this.alCerrar) {
            const alCerrar = this.alCerrar;
            this.alCerrar = null;
            alCerrar();
        }
    }

    obtenerColumnas() {
        return this.utilidades.obtenerJson(
            "api/superapi.php?ruta=columnas&tabla=" +
            encodeURIComponent(this.tabla)
        );
    }

    plantilla(columna) {
        if (
            columna.tipo_formulario === "ENUM" ||
            this.esRelacion(columna)
        ) {
            return document.querySelector("#plantilla-select");
        }
        let tipo = columna.type.toUpperCase();
        if (tipo.includes("DATETIME") || tipo.includes("TIMESTAMP")) {
            return document.querySelector("#plantilla-datetime");
        }
        if (tipo.includes("DATE")) {
            return document.querySelector("#plantilla-date");
        }
        if (
            tipo.includes("INT") || tipo.includes("REAL") ||
            tipo.includes("NUM") || tipo.includes("DEC") ||
            tipo.includes("FLOA") || tipo.includes("DOUB")
        ) {
            return document.querySelector("#plantilla-number");
        }
        return document.querySelector("#plantilla-input");
    }

    crearControl(columna, registro) {
        if (columna.tipo_formulario === "BOOLEAN") {
            return Promise.resolve(this.crearControlSiNo(columna, registro));
        }
        let instancia = this.plantilla(columna).content.cloneNode(true);
        let etiqueta = instancia.querySelector("label");
        let control = instancia.querySelector("input, select");
        // E-36: el nombre del campo sale de «campos» en el fichero de idioma.
        etiqueta.textContent = this.utilidades.nombreCampo(columna.name);
        // E-93: pulsar el nombre lleva al campo, y el lector de pantalla lo dice.
        control.id = "campo-" + this.tabla + "-" + columna.name;
        etiqueta.htmlFor = control.id;
        control.name = columna.name;
        control.required = columna.required;
        // E-24: el código postal y el DNI se comprueban en el servidor; aquí solo se orienta.
        if (columna.name === "codigo_postal") {
            control.pattern = "[0-9]{5}";
            control.inputMode = "numeric";
            control.title = idioma.texto("formulario.codigo_postal_ayuda");
        }
        if (this.tabla === "usuarios" && columna.name === "DNI") {
            control.pattern = "([0-9]{8}|[XYZxyz][0-9]{7})[A-Za-z]";
            control.title = idioma.texto("formulario.dni_ayuda");
        }

        let limite = this.utilidades.limiteTexto(columna.type);
        if (limite !== null && control.tagName === "INPUT") {
            control.maxLength = limite;
        }
        if (
            control.tagName === "INPUT" &&
            ["DECIMAL", "NUMERIC", "REAL", "FLOAT", "DOUBLE"]
                .some((tipo) => columna.type.toUpperCase().includes(tipo))
        ) {
            control.step = "0.01";
            control.min = "0";
            control.inputMode = "decimal";
        }

        if (columna.tipo_formulario === "PASSWORD") {
            // El servidor nunca envía la contraseña: el campo empieza vacío.
            // Las reglas se comprueban en el servidor; aquí solo se orienta al usuario.
            control.type = "password";
            control.value = "";
            control.autocomplete = "new-password";
            const minima = Number(document.documentElement.dataset.contrasenaMinima || 8);
            control.minLength = minima;
            control.required = registro === null;
            control.placeholder = registro === null
                ? idioma.texto("formulario.contrasena_nueva", {n: minima})
                : idioma.texto("formulario.contrasena_mantener");
            verContrasena.poner(control);
            return Promise.resolve(instancia);
        }

        if (control.tagName !== "SELECT") {
            control.value = registro?.[columna.name]
                ?? columna.defaultValue
                ?? "";
            return Promise.resolve(instancia);
        }

        const relacion = this.obtenerRelacion(columna);
        let opciones = relacion !== null
            ? this.obtenerOpcionesRelacion(relacion, columna).then((registros) =>
                registros.map((registroRelacionado) => ({
                    valor: registroRelacionado[relacion.campo_valor],
                    etiqueta: this.etiquetaRelacion(registroRelacionado)
                }))
            )
            : Promise.resolve(columna.options.map((valor) => ({
                valor,
                etiqueta: this.etiquetaOpcion(columna, valor)
            })));

        return opciones.then((valores) => {
            if (!columna.required) {
                valores.unshift({
                    valor: "",
                    etiqueta: this.tabla === "eventos" &&
                        columna.name === "seccion"
                        ? idioma.texto("formulario.todas")
                        : idioma.texto("formulario.sin_asignar")
                });
            }

            valores.forEach((opcion) => {
                let elemento = document.createElement("option");
                elemento.value = opcion.valor;
                elemento.textContent = opcion.etiqueta;
                control.appendChild(elemento);
            });
            const valorActual = registro?.[columna.name]
                ?? columna.defaultValue;
            const valorInicial = valorActual ?? (columna.required
                ? valores[0]?.valor ?? ""
                : "");
            control.value = valorInicial;
            return instancia;
        });
    }

    // Campos de sí o no (por ejemplo «circular» en eventos): dos opciones con
    // botones de radio en lugar de un desplegable.
    crearControlSiNo(columna, registro) {
        const grupo = document.createElement("fieldset");
        grupo.className = "campo campo-si-no";
        const leyenda = document.createElement("legend");
        leyenda.textContent = this.utilidades.nombreCampo(columna.name);
        grupo.appendChild(leyenda);
        const valorActual = registro?.[columna.name] ?? columna.defaultValue;
        const marcado = ["1", 1, true, "true"].includes(valorActual) ? "1" : "0";
        const opciones = document.createElement("div");
        opciones.className = "opciones-si-no";
        [["1", idioma.texto("comun.si")], ["0", idioma.texto("comun.no")]].forEach(([valor, texto]) => {
            const etiqueta = document.createElement("label");
            const control = document.createElement("input");
            control.type = "radio";
            control.name = columna.name;
            control.value = valor;
            control.checked = valor === marcado;
            control.required = true;
            etiqueta.append(control, " " + texto);
            opciones.appendChild(etiqueta);
        });
        grupo.appendChild(opciones);
        return grupo;
    }

    // Nombre visible de un valor de una lista (ENUM). Se guarda en la base tal cual; solo se
    // traduce cómo se muestra, con «valores.<columna>.<valor>» en el fichero de idioma (E-36).
    etiquetaOpcion(columna, valor) {
        if (
            (this.tabla === "eventos" && columna.name === "tipo") ||
            (this.tabla === "facturas" && columna.name === "categoria")
        ) {
            const etiquetas = document.documentElement.dataset
                [this.tabla === "eventos"
                    ? "nombresTiposEvento" : "categoriasFactura"];
            if (etiquetas) {
                try {
                    const datos = JSON.parse(etiquetas);
                    const etiqueta = Array.isArray(datos)
                        ? datos.find((dato) => dato.codigo === valor)?.nombre
                        : datos[valor];
                    return etiqueta || this.utilidades.capitalizar(valor);
                } catch (error) {
                    return this.utilidades.capitalizar(valor);
                }
            }
        }
        return idioma.textoOpcional("valores." + columna.name + "." + valor, this.utilidades.capitalizar(valor));
    }

    crearControlSecciones(registro) {
        let secciones = [];
        try {
            secciones = JSON.parse(
                document.documentElement.dataset.secciones || "[]"
            ).filter((seccion) => Number(seccion.activo) === 1 ||
                seccion.activo === true);
        } catch (error) {
            throw new Error(idioma.texto("formulario.error_secciones"));
        }
        const convocadas = new Set(registro?.convocatorias || []);
        const grupo = document.createElement("fieldset");
        grupo.className = "campo campo-secciones";
        const leyenda = document.createElement("legend");
        leyenda.textContent = idioma.texto("formulario.secciones_convocadas");
        grupo.appendChild(leyenda);

        const todas = document.createElement("label");
        todas.className = "opcion-seccion";
        const todasControl = document.createElement("input");
        todasControl.type = "checkbox";
        todasControl.name = "convocatorias_todas";
        todasControl.checked = registro === null || convocadas.size === 0;
        todas.append(todasControl, " " + idioma.texto("formulario.todas_secciones"));
        grupo.appendChild(todas);

        const convocadasNoActivas = Array.from(convocadas)
            .filter((codigo) => !secciones.some(
                (seccion) => seccion.codigo === codigo
            ))
            .map((codigo) => ({
                codigo,
                nombre: idioma.texto("formulario.seccion_archivada", {codigo}),
                activo: false
            }));
        [...secciones, ...convocadasNoActivas].forEach((seccion) => {
            const opcion = document.createElement("label");
            // E-50: marcada, se resalta con el color de su sección (configuracion.js da el color
            // a la clase color-seccion-<código>)
            opcion.className = "opcion-seccion color-seccion-" + seccion.codigo;
            const control = document.createElement("input");
            control.type = "checkbox";
            control.name = "convocatorias";
            control.value = seccion.codigo;
            control.checked = convocadas.has(seccion.codigo);
            control.disabled = todasControl.checked;
            opcion.append(control, " " + seccion.nombre);
            grupo.appendChild(opcion);
        });
        todasControl.addEventListener("change", () => {
            grupo.querySelectorAll('input[name="convocatorias"]')
                .forEach((control) => {
                    control.disabled = todasControl.checked;
                    if (todasControl.checked) {
                        control.checked = false;
                    }
                });
        });
        this.controlSecciones = grupo;
        return Promise.resolve(grupo);
    }

    obtenerRelacion(columna) {
        if (columna.relation !== null) {
            return columna.relation;
        }
        const relaciones = {
            "eventos.id_responsable": {
                tabla: "usuarios",
                campo_valor: "id"
            },
            "facturas.responsable_id": {
                tabla: "usuarios",
                campo_valor: "id"
            }
        };
        return relaciones[this.tabla + "." + columna.name] || null;
    }

    esRelacion(columna) {
        return this.obtenerRelacion(columna) !== null;
    }

    // Educandos del usuario (E-24): una fila por educando con dos desplegables, el
    // educando y su relación (madre, padre o tutor legal, opcional), del mismo tipo que
    // los de las relaciones del resto de formularios (por ejemplo, el responsable de un evento).
    crearControlEducandos(registro) {
        return Promise.all([
            this.obtenerOpcionesTabla("educandos"),
            registro
                ? this.utilidades.obtenerJson(
                    "api/superapi.php?ruta=educandos_usuario&usuario=" +
                    encodeURIComponent(registro.id)
                )
                : Promise.resolve([])
        ]).then(([educandos, seleccionados]) => {
            const grupo = document.createElement("fieldset");
            grupo.className = "campo campo-educandos";
            const leyenda = document.createElement("legend");
            leyenda.textContent = idioma.texto("formulario.educandos_relacionados");
            const lista = document.createElement("div");
            lista.className = "lista-vinculos";
            const relaciones = [
                ["", idioma.texto("formulario.relacion_sin_indicar")],
                ...["madre", "padre", "tutor_legal"].map((relacion) => [relacion, idioma.texto("relaciones." + relacion)])
            ];
            const crearSelect = (opciones, valor, nombre, etiqueta) => {
                const control = document.createElement("select");
                control.name = nombre;
                control.setAttribute("aria-label", etiqueta);
                opciones.forEach(([valorOpcion, texto]) => {
                    const opcion = document.createElement("option");
                    opcion.value = valorOpcion;
                    opcion.textContent = texto;
                    control.appendChild(opcion);
                });
                control.value = valor ?? "";
                return control;
            };
            const opcionesEducando = [
                ["", idioma.texto("formulario.elige_educando")],
                ...educandos.map((educando) => [
                    String(educando.id),
                    this.etiquetaRelacion(educando)
                ])
            ];
            const anadirFila = (vinculo = null) => {
                const fila = document.createElement("div");
                fila.className = "fila-vinculo";
                const quitar = document.createElement("button");
                quitar.type = "button";
                quitar.className = "boton boton-borrar";
                quitar.textContent = idioma.texto("formulario.quitar");
                quitar.onclick = () => fila.remove();
                fila.append(
                    crearSelect(opcionesEducando, vinculo ? String(vinculo.id) : "",
                        "vinculo_educando", idioma.texto("formulario.educando")),
                    crearSelect(relaciones, vinculo?.relacion, "vinculo_relacion", idioma.texto("formulario.relacion")),
                    quitar
                );
                lista.appendChild(fila);
                return fila;
            };
            seleccionados.forEach((vinculo) => anadirFila(vinculo));
            const anadir = document.createElement("button");
            anadir.type = "button";
            anadir.className = "boton boton-crear";
            anadir.textContent = idioma.texto("formulario.anadir_educando");
            anadir.onclick = () => anadirFila().querySelector("select").focus();
            grupo.append(leyenda, lista, anadir);
            this.controlEducandos = grupo;
            return grupo;
        });
    }

    // Cargos del usuario (E-13): exactamente un cargo básico (opción única) y
    // cualquier número de cargos adicionales (casillas), agrupados por comisión (E-29).
    crearControlRoles(registro) {
        return this.utilidades.obtenerJson("api/superapi.php?ruta=roles")
            .then((datos) => {
                const actuales = new Set(registro?.roles_codigos || []);
                const grupo = document.createElement("fieldset");
                grupo.className = "campo campo-cargos";
                const leyenda = document.createElement("legend");
                leyenda.textContent = idioma.texto("formulario.cargos");
                grupo.appendChild(leyenda);

                const crearOpcion = (rol, tipo) => {
                    const etiqueta = document.createElement("label");
                    etiqueta.className = "opcion-cargo";
                    const control = document.createElement("input");
                    control.type = tipo;
                    control.name = tipo === "radio" ? "cargo_basico" : "cargos_adicionales";
                    control.value = rol.codigo;
                    control.checked = actuales.has(rol.codigo);
                    control.required = tipo === "radio";
                    etiqueta.append(control, " " + rol.nombre);
                    return etiqueta;
                };
                const activos = (datos.roles || []).filter((rol) => rol.activo);
                const basicos = document.createElement("div");
                basicos.className = "lista-cargos";
                activos.filter((rol) => rol.basico)
                    .forEach((rol) => basicos.appendChild(crearOpcion(rol, "radio")));
                grupo.appendChild(basicos);
                // E-37: la aplicación no puede comprobarlo; se recuerda a quien crea la cuenta.
                const aviso = document.createElement("small");
                aviso.textContent = idioma.texto("formulario.aviso_cudu");
                grupo.appendChild(aviso);

                // E-29: los cargos adicionales, agrupados por comisión (en el orden de las
                // comisiones). Los que no tienen comisión, o la tienen desactivada, van al final.
                const adicionales = activos.filter((rol) => !rol.basico);
                if (adicionales.length > 0) {
                    const titulo = document.createElement("small");
                    titulo.textContent = idioma.texto("formulario.cargos_adicionales");
                    const zona = document.createElement("div");
                    zona.className = "grupos-cargos";
                    const comisiones = (datos.comisiones || []).filter((comision) => comision.activo);
                    const grupos = [
                        ...comisiones.map((comision) => [
                            comision.nombre,
                            adicionales.filter((rol) => rol.comision === comision.codigo)
                        ]),
                        [
                            idioma.texto("formulario.otros_cargos"),
                            adicionales.filter((rol) => !comisiones.some((comision) => comision.codigo === rol.comision))
                        ]
                    ].filter(([, cargos]) => cargos.length > 0);
                    grupos.forEach(([nombre, cargos]) => {
                        const bloque = document.createElement("div");
                        bloque.className = "grupo-cargos";
                        bloque.setAttribute("role", "group");
                        const encabezado = document.createElement("span");
                        encabezado.className = "titulo-grupo-cargos";
                        encabezado.id = "grupo-cargos-" + Math.random().toString(36).slice(2);
                        encabezado.textContent = nombre;
                        bloque.setAttribute("aria-labelledby", encabezado.id);
                        const lista = document.createElement("div");
                        lista.className = "lista-cargos";
                        cargos.forEach((rol) => lista.appendChild(crearOpcion(rol, "checkbox")));
                        bloque.append(encabezado, lista);
                        zona.appendChild(bloque);
                    });
                    // E-42: el tutor no puede tener cargos adicionales (lo exige el servidor);
                    // aquí solo se avisa antes de guardar.
                    const nota = document.createElement("small");
                    nota.className = "nota-cargos-tutor";
                    nota.textContent = idioma.texto("formulario.tutor_sin_adicionales");
                    grupo.append(titulo, zona, nota);
                    const ajustarAdicionales = () => {
                        const esTutor = grupo.querySelector("input[name='cargo_basico']:checked")?.value === "tutor";
                        zona.querySelectorAll("input[type='checkbox']").forEach((casilla) => {
                            if (esTutor) {
                                casilla.checked = false;
                            }
                            casilla.disabled = esTutor;
                        });
                        nota.hidden = !esTutor;
                    };
                    basicos.addEventListener("change", ajustarAdicionales);
                    ajustarAdicionales();
                }
                this.controlRoles = grupo;
                return grupo;
            });
    }

    obtenerOpcionesTabla(tabla) {
        return this.utilidades.obtenerJson(
            "api/superapi.php?ruta=tabla&tabla=" + encodeURIComponent(tabla)
        ).then((datos) => datos.registros || []);
    }

    obtenerOpcionesRelacion(relacion, columna) {
        return this.utilidades.obtenerJson(
            "api/superapi.php?ruta=tabla&tabla=" +
            encodeURIComponent(relacion.tabla)
        ).then((datos) => this.filtrarRelaciones(
            datos.registros,
            columna
        ));
    }

    etiquetaRelacion(relacion) {
        const nombreCompleto = [relacion.nombre, relacion.apellidos]
            .filter(Boolean)
            .join(" ");
        return nombreCompleto
            || relacion.descripcion
            || relacion.email
            || relacion.id;
    }

    filtrarRelaciones(registros, columna) {
        // Responsables posibles según el cargo y los permisos (E-13).
        let filtros = {
            "eventos.id_responsable": {
                rol_basico: ["scouter", "administrador"]
            },
            "facturas.responsable_id": {
                puede_tener_facturas: [true]
            }
        };
        let filtro = filtros[this.tabla + "." + columna.name];

        if (!filtro) {
            return registros;
        }

        return registros.filter((registro) =>
            Object.entries(filtro).every(([campo, valores]) =>
                valores.includes(registro[campo])
            )
        );
    }

    guardar(evento, columnas, registro) {
        evento.preventDefault();
        let datos = {};
        columnas.forEach((columna) => {
            let valor = this.formulario.elements[columna.name].value;
            if (columna.tipo_formulario === "PASSWORD") {
                datos[columna.name] = valor;
                return;
            }
            datos[columna.name] =
                valor === "" && !columna.required ? null : valor;
        });
        if (this.controlRoles) {
            const basico = this.controlRoles.querySelector(
                '[name="cargo_basico"]:checked'
            );
            datos.roles = [
                ...(basico ? [basico.value] : []),
                ...Array.from(this.controlRoles.querySelectorAll(
                    '[name="cargos_adicionales"]:checked'
                )).map((control) => control.value)
            ];
        }
        if (this.controlEducandos) {
            const vinculos = Array.from(
                this.controlEducandos.querySelectorAll(".fila-vinculo")
            ).map((fila) => ({
                id: Number(fila.querySelector('[name="vinculo_educando"]').value),
                relacion: fila.querySelector('[name="vinculo_relacion"]').value || null
            })).filter((vinculo) => vinculo.id > 0);
            if (new Set(vinculos.map((vinculo) => vinculo.id)).size !== vinculos.length) {
                this.utilidades.mostrarErrorFormulario(this.formulario, new Error(idioma.texto("formulario.educando_repetido")));
                return Promise.resolve();
            }
            datos.educandos_relacionados = vinculos;
        }
        if (this.controlSecciones) {
            const todas = this.controlSecciones.querySelector(
                '[name="convocatorias_todas"]'
            ).checked;
            const seleccionadas = Array.from(
                this.controlSecciones.querySelectorAll(
                    '[name="convocatorias"]'
                )
            ).filter((control) => control.checked);
            if (!todas && seleccionadas.length === 0) {
                this.utilidades.mostrarErrorFormulario(this.formulario, new Error(idioma.texto("formulario.elige_seccion")));
                return Promise.resolve();
            }
            datos.convocatorias = todas
                ? []
                : seleccionadas
                    .map((control) => control.value);
        }

        let formData = new FormData();
        formData.append("tabla", this.tabla);
        formData.append("datos", JSON.stringify(datos));
        let ruta = "crear";
        if (registro !== null) {
            ruta = "editar";
            formData.append(
                "id",
                registro[this.clavePrimaria]
            );
            formData.append("primaryKey", this.clavePrimaria);
        }
        // E-95: mientras se envía no se puede volver a pulsar: el segundo envío diría «repetido».
        const formulario = this.formulario;
        const boton = formulario.querySelector('.acciones-formulario [type="submit"]');
        this.utilidades.quitarErrorFormulario(formulario);
        boton.disabled = true;
        return this.utilidades.enviarFormulario("api/superapi.php?ruta=" + ruta, formData).then(
            // Ya está guardado: si falla al repintar la pantalla, no es un error del formulario.
            () => Promise.resolve().then(() => this.alGuardar())
                .catch((error) => alert(error.message))
                .then(() => this.cerrar()),
            (error) => {
                boton.disabled = false;
                this.utilidades.mostrarErrorFormulario(formulario, error);
            }
        );
    }

}
