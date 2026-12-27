// Alta de un educando con su ficha de inscripción (E-84).
// Tres pasos en la misma ventana: subir la ficha, revisar lo leído junto a ella y ver el
// resultado con las contraseñas provisionales. El servidor (api/documentos.php, alta_*) lee el
// PDF, busca las cuentas que ya existen y vuelve a comprobarlo todo al crear.
class IngeriarAltaFicha {
    constructor({utilidades, formulario, alTerminar}) {
        this.utilidades = utilidades;
        // La ventana es la de los formularios: se cierra igual (×, fondo y Escape).
        this.formulario = formulario;
        this.alTerminar = alTerminar;
    }

    puede() {
        return this.utilidades.tienePermiso("educandos.gestionar") && this.utilidades.tienePermiso("documentos.revisar");
    }

    // Interfaz móvil (E-48), no el tamaño de la pantalla.
    get enMovil() {
        return document.body.classList.contains("modo-movil");
    }

    // ---------- Paso 1: la ficha ----------

    abrir() {
        this.archivo = null;
        this.formulario.ultimoElementoActivo = document.activeElement;
        const paso = document.createElement("form");
        paso.className = "formulario vista-superficie vista-formulario";
        const ayuda = this.parrafo(idioma.texto("alta_ficha.ayuda"), "aviso-obligatorios");
        const campo = this.campo("archivo", idioma.texto("alta_ficha.archivo"), {type: "file", required: true,
            accept: ".pdf,.docx,image/jpeg,image/png"});
        const leer = this.boton(idioma.texto("alta_ficha.leer"), "boton-crear", "submit");
        const cancelar = this.boton(idioma.texto("comun.cancelar"), "boton-cancelar");
        cancelar.onclick = () => this.formulario.cerrar();
        const enviar = (archivo) => {
            const botones = paso.querySelectorAll("button:not(.boton-cancelar), input");
            botones.forEach((boton) => {
                boton.disabled = true;
            });
            leer.textContent = idioma.texto("comun.cargando");
            // Una foto que no quepa en el máximo se reduce en el propio móvil (E-61).
            Promise.resolve(archivo.type.startsWith("image/") ? IngeriarFoto.preparar(archivo) : archivo)
                .then((preparado) => {
                    this.archivo = preparado;
                    const datos = new FormData();
                    datos.append("archivo", preparado);
                    if (this.enMovil) {
                        datos.append("vista", "1");
                    }
                    return this.enviar("alta_leer", datos);
                })
                .then((propuesta) => paso.isConnected && this.revisar(propuesta))
                .catch((error) => alert(error.message))
                .finally(() => {
                    botones.forEach((boton) => {
                        boton.disabled = false;
                    });
                    leer.textContent = idioma.texto("alta_ficha.leer");
                });
        };
        paso.append(ayuda, campo);
        // E-85: en móviles y tabletas, también con la cámara. La foto se lee al hacerla.
        if (IngeriarFoto.disponible) {
            const camara = IngeriarFoto.crearEntrada();
            camara.hidden = true;
            camara.onchange = () => camara.files[0] && enviar(camara.files[0]);
            const foto = this.boton(idioma.texto("comun.hacer_foto"), "boton-cancelar");
            foto.onclick = () => camara.click();
            paso.append(foto, camara);
        }
        paso.appendChild(this.acciones(leer, cancelar));
        paso.onsubmit = (evento) => {
            evento.preventDefault();
            enviar(paso.elements.archivo.files[0]);
        };
        this.mostrar(idioma.texto("alta_ficha.titulo"), paso);
        paso.elements.archivo.focus();
    }

    // ---------- Paso 2: revisar ----------

    revisar(propuesta) {
        const formulario = document.createElement("form");
        formulario.className = "formulario vista-superficie vista-formulario alta-ficha-datos";
        this.datos = formulario;

        formulario.append(this.parrafo(
            idioma.texto(propuesta.leidos ? "alta_ficha.leida" : "alta_ficha.sin_campos"), "aviso-alta-ficha"));

        // Educando
        const educando = this.grupo(idioma.texto("alta_ficha.educando"));
        ["nombre", "apellidos", "DNI", "naz"].forEach((nombre) => educando.appendChild(this.campo(
            "educando-" + nombre, this.utilidades.nombreCampo(nombre), {
                type: nombre === "naz" ? "date" : "text",
                required: true,
                maxLength: {nombre: 100, apellidos: 150, DNI: 12}[nombre],
                value: propuesta.educando[nombre]
            })));
        this.avisoEducando = document.createElement("div");
        this.avisoEducando.className = "estado-cuenta-alta";
        this.avisoEducando.setAttribute("role", "status");
        educando.appendChild(this.avisoEducando);

        // Tutores: la ficha tiene sitio para dos. Si no se ha leído ninguno, el segundo sale quitado.
        this.tutores = [0, 1].map((indice) => this.crearTutor(indice, propuesta.tutores[indice] || null,
            indice === 0 || Boolean(propuesta.tutores[indice])));

        // Domicilio
        const domicilio = this.grupo(idioma.texto("alta_ficha.domicilio"), idioma.texto("alta_ficha.domicilio_ayuda"));
        [["direccion", 200], ["codigo_postal", 5], ["municipio", 100], ["provincia", 100]].forEach(([nombre, maximo]) =>
            domicilio.appendChild(this.campo("domicilio-" + nombre, this.utilidades.nombreCampo(nombre), {
                type: "text", maxLength: maximo, value: propuesta.domicilio[nombre],
                ...(nombre === "codigo_postal" ? {pattern: "[0-9]{5}", title: idioma.texto("formulario.codigo_postal_ayuda")} : {})
            })));

        // Permisos: los mismos controles que al revisar una ficha (E-20).
        const permisos = this.grupo(idioma.texto("alta_ficha.permisos"), idioma.texto("alta_ficha.permisos_ayuda"));
        this.permisos = Object.keys(propuesta.permisos);
        this.permisos.forEach((codigo) => {
            const fila = document.createElement("fieldset");
            fila.className = "fila-permiso";
            const leyenda = document.createElement("legend");
            leyenda.textContent = idioma.texto("permisos_educando." + codigo);
            fila.appendChild(leyenda);
            ["si", "no"].forEach((valor) => fila.appendChild(this.opcion(
                "radio", "permiso-" + codigo, valor, idioma.texto("comun." + valor),
                propuesta.permisos[codigo] === valor, "opcion-permiso", true)));
            permisos.appendChild(fila);
        });

        const crear = this.boton(idioma.texto("alta_ficha.crear"), "boton-crear", "submit");
        const cancelar = this.boton(idioma.texto("comun.cancelar"), "boton-cancelar");
        cancelar.onclick = () => this.formulario.cerrar();
        formulario.append(educando, ...this.tutores.map((tutor) => tutor.grupo), domicilio, permisos,
            this.acciones(crear, cancelar));

        // Al cambiar un dato que identifica a alguien se vuelve a mirar si ya existe.
        formulario.addEventListener("change", (evento) => {
            if (/-(DNI|email|telefono)$/.test(evento.target.name)) {
                this.comprobar().catch(() => null);
            }
        });
        formulario.onsubmit = (evento) => {
            evento.preventDefault();
            crear.disabled = true;
            // Se comprueba otra vez: puede aparecer una cuenta que haya que elegir.
            this.comprobar()
                .then(() => formulario.isConnected && formulario.reportValidity() ? this.crear() : null)
                .catch((error) => alert(error.message))
                .finally(() => {
                    crear.disabled = false;
                });
        };

        const paso = document.createElement("div");
        paso.className = "alta-ficha";
        paso.append(this.crearVista(propuesta), formulario);
        this.mostrar(idioma.texto("alta_ficha.titulo"), paso, "alta_ficha.confirmar_cerrar");
        this.pintarExistentes(propuesta.existentes);
        this.utilidades.avisoObligatorios(formulario);
    }

    crearTutor(indice, datos, incluido) {
        const prefijo = "tutor" + indice + "-";
        const grupo = this.grupo(idioma.texto("alta_ficha.tutor", {n: indice + 1}));
        const incluir = this.opcion("checkbox", prefijo + "incluir", "1", idioma.texto("alta_ficha.incluir"), incluido, "casilla-alta-ficha");
        const cuerpo = document.createElement("div");
        cuerpo.className = "campos-alta-ficha";
        const estado = document.createElement("div");
        estado.className = "estado-cuenta-alta";
        estado.setAttribute("role", "status");
        const relacion = this.campo(prefijo + "relacion", this.utilidades.nombreCampo("relacion"), {}, "select");
        relacion.querySelector("select").append(new Option(idioma.texto("formulario.relacion_sin_indicar"), ""),
            ...["madre", "padre", "tutor_legal"].map((codigo) => new Option(idioma.texto("relaciones." + codigo), codigo)));
        cuerpo.append(
            estado,
            ...[["nombre", 100, "text"], ["apellidos", 150, "text"], ["telefono", 20, "tel"], ["email", 254, "email"], ["DNI", 12, "text"]]
                .map(([nombre, maximo, tipo]) => this.campo(prefijo + nombre, this.utilidades.nombreCampo(nombre),
                    {type: tipo, maxLength: maximo, value: datos?.[nombre] || ""})),
            relacion,
            this.opcion("checkbox", prefijo + "mismo_domicilio", "1", idioma.texto("alta_ficha.mismo_domicilio"), true, "casilla-alta-ficha")
        );
        grupo.append(incluir, cuerpo);
        const tutor = {prefijo, grupo, cuerpo, estado, cuentas: [], incluir: incluir.querySelector("input")};
        tutor.incluir.onchange = () => this.actualizarTutor(tutor);
        this.actualizarTutor(tutor);
        return tutor;
    }

    // Una persona quitada no se envía ni se exige; a una que ya tiene cuenta no se le piden los
    // datos que faltan, porque los suyos no cambian.
    actualizarTutor(tutor) {
        tutor.cuerpo.hidden = !tutor.incluir.checked;
        tutor.cuerpo.querySelectorAll("input, select").forEach((control) => {
            control.disabled = !tutor.incluir.checked;
            if (/-(nombre|apellidos|telefono|email)$/.test(control.name)) {
                control.required = tutor.cuentas.length === 0;
            }
        });
        const domicilio = tutor.cuerpo.querySelector("[name$=mismo_domicilio]").closest("label");
        domicilio.hidden = tutor.cuentas.length > 0;
    }

    valor(nombre) {
        return this.datos.elements[nombre]?.value.trim() || "";
    }

    leerTutor(tutor) {
        const datos = {};
        ["nombre", "apellidos", "telefono", "email", "DNI", "relacion"].forEach((nombre) => {
            datos[nombre] = this.valor(tutor.prefijo + nombre);
        });
        datos.mismo_domicilio = this.datos.elements[tutor.prefijo + "mismo_domicilio"].checked;
        datos.id_usuario = this.cuentaElegida(tutor);
        return datos;
    }

    cuentaElegida(tutor) {
        return tutor.cuentas.find((cuenta) => cuenta.segura)?.id
            || Number(tutor.estado.querySelector("input:checked")?.value) || null;
    }

    leerEducando() {
        return Object.fromEntries(["nombre", "apellidos", "DNI", "naz"].map((nombre) => [nombre, this.valor("educando-" + nombre)]));
    }

    // Solo vale la última respuesta: se puede cambiar otro dato mientras llega la anterior.
    comprobar() {
        const turno = this.turno = (this.turno || 0) + 1;
        const datos = new FormData();
        datos.append("datos", JSON.stringify({
            educando: this.leerEducando(),
            tutores: this.tutores.map((tutor) => this.leerTutor(tutor))
        }));
        return this.enviar("alta_comprobar", datos).then((existentes) => {
            if (turno === this.turno) {
                this.pintarExistentes(existentes);
            }
        });
    }

    pintarExistentes(existentes) {
        const educando = existentes.educando;
        const reactivar = this.datos.elements.reactivar?.checked || false;
        this.avisoEducando.replaceChildren();
        this.avisoEducando.classList.toggle("dudosa", Boolean(educando));
        if (educando) {
            this.avisoEducando.appendChild(this.parrafo(idioma.texto(
                educando.baja ? "alta_ficha.educando_baja" : "alta_ficha.educando_existe", {nombre: educando.nombre})));
            if (educando.baja) {
                this.avisoEducando.appendChild(this.opcion("checkbox", "reactivar", "1",
                    idioma.texto("alta_ficha.reactivar"), reactivar, "casilla-alta-ficha", true));
            }
        }
        this.tutores.forEach((tutor, indice) => {
            const elegida = this.cuentaElegida(tutor);
            tutor.cuentas = existentes.tutores[indice] || [];
            const segura = tutor.cuentas.find((cuenta) => cuenta.segura);
            tutor.estado.classList.toggle("dudosa", tutor.cuentas.length > 0 && !segura);
            if (tutor.cuentas.length === 0 || segura) {
                tutor.estado.replaceChildren(this.parrafo(segura
                    ? idioma.texto("alta_ficha.cuenta_segura", {nombre: segura.nombre})
                    : idioma.texto("alta_ficha.cuenta_nueva")));
            } else {
                tutor.estado.replaceChildren(
                    this.parrafo(idioma.texto("alta_ficha.cuenta_dudosa")),
                    ...tutor.cuentas.map((cuenta) => this.opcion("radio", tutor.prefijo + "cuenta", cuenta.id,
                        idioma.texto("alta_ficha.cuenta_opcion", {
                            nombre: cuenta.nombre,
                            datos: cuenta.coincide.map((campo) => this.utilidades.nombreCampo(campo)).join(", ")
                        }), cuenta.id === elegida, "casilla-alta-ficha", true))
                );
            }
            this.actualizarTutor(tutor);
        });
    }

    crear() {
        const datos = new FormData();
        datos.append("archivo", this.archivo);
        datos.append("datos", JSON.stringify({
            educando: this.leerEducando(),
            reactivar: this.datos.elements.reactivar?.checked || false,
            domicilio: Object.fromEntries(["direccion", "codigo_postal", "municipio", "provincia"]
                .map((nombre) => [nombre, this.valor("domicilio-" + nombre)])),
            tutores: this.tutores.filter((tutor) => tutor.incluir.checked).map((tutor) => this.leerTutor(tutor)),
            permisos: Object.fromEntries(this.permisos.map((codigo) => [codigo, this.valor("permiso-" + codigo)]))
        }));
        return this.enviar("alta_crear", datos).then((resultado) => this.terminar(resultado));
    }

    // ---------- Paso 3: resultado ----------

    terminar(resultado) {
        const paso = document.createElement("div");
        paso.className = "alta-ficha-hecha";
        paso.append(this.parrafo(idioma.texto("alta_ficha.hecho_educando", {nombre: resultado.educando})),
            ...resultado.vinculadas.map((nombre) => this.parrafo(idioma.texto("alta_ficha.vinculada", {nombre}))));
        if (resultado.cuentas.length) {
            const titulo = document.createElement("h3");
            titulo.textContent = idioma.texto("alta_ficha.cuentas");
            paso.append(titulo, this.parrafo(idioma.texto("alta_ficha.cuentas_ayuda"), "aviso-alta-ficha"),
                ...resultado.cuentas.map((cuenta) => this.crearCuenta(cuenta)));
        }
        const cerrar = this.boton(idioma.texto("comun.cerrar"), "boton-crear");
        cerrar.onclick = () => this.formulario.cerrar();
        paso.appendChild(this.acciones(cerrar));
        this.mostrar(idioma.texto("alta_ficha.hecho"), paso, resultado.cuentas.length ? "alta_ficha.confirmar_contrasenas" : null);
        this.formulario.alCerrar = this.alTerminar;
    }

    crearCuenta(cuenta) {
        const tarjeta = document.createElement("article");
        tarjeta.className = "cuenta-alta-ficha vista-superficie";
        const nombre = document.createElement("strong");
        nombre.textContent = cuenta.nombre;
        const contrasena = document.createElement("code");
        contrasena.textContent = cuenta.contrasena;
        const linea = this.parrafo(idioma.texto("alta_ficha.contrasena") + ": ");
        linea.appendChild(contrasena);
        tarjeta.append(nombre, this.parrafo(cuenta.email), linea);
        // El portapapeles solo existe con HTTPS o en local; sin él, se copia a mano.
        if (navigator.clipboard) {
            const copiar = this.boton(idioma.texto("alta_ficha.copiar"), "boton-cancelar");
            copiar.onclick = () => navigator.clipboard.writeText(idioma.texto("alta_ficha.mensaje", {
                direccion: new URL("login.html", document.baseURI).href,
                email: cuenta.email,
                contrasena: cuenta.contrasena
            })).then(() => {
                copiar.textContent = idioma.texto("alta_ficha.copiado");
            }).catch((error) => alert(error.message));
            tarjeta.appendChild(copiar);
        }
        return tarjeta;
    }

    // ---------- Piezas ----------

    enviar(accion, datos) {
        return this.utilidades.enviarFormulario("api/documentos.php?accion=" + accion, datos);
    }

    // Cambia el contenido de la ventana. «confirmar»: texto que se pregunta antes de cerrarla.
    mostrar(titulo, paso, confirmar = null) {
        const {modal, contenedor} = this.formulario;
        modal.classList.remove("modal-asistencia");
        modal.classList.toggle("modal-alta-ficha", paso.classList.contains("alta-ficha"));
        contenedor.replaceChildren(this.utilidades.crearCabeceraModal(titulo), paso);
        contenedor.scrollTop = 0;
        this.formulario.antesDeCerrar = confirmar ? () => confirm(idioma.texto(confirmar)) : null;
        modal.hidden = false;
        document.body.classList.add("modal-abierto");
    }

    // La ficha, para tenerla a la vista mientras se revisa. No sale del navegador: es el archivo elegido.
    crearVista(propuesta) {
        if (this.enMovil && (this.archivo.type.startsWith("image/") || propuesta.paginas.length)) {
            return this.crearVistaMovil(propuesta);
        }
        const vista = document.createElement("aside");
        vista.className = "vista-alta-ficha";
        const url = URL.createObjectURL(this.archivo);
        const enlace = document.createElement("a");
        enlace.href = url;
        enlace.target = "_blank";
        enlace.rel = "noopener";
        enlace.textContent = idioma.texto("alta_ficha.ver_ficha");
        vista.appendChild(enlace);
        if (this.archivo.type === "application/pdf" || this.archivo.type.startsWith("image/")) {
            const documento = document.createElement(this.archivo.type === "application/pdf" ? "iframe" : "img");
            documento.src = url;
            documento[documento.tagName === "IMG" ? "alt" : "title"] = idioma.texto("alta_ficha.vista");
            vista.appendChild(documento);
        }
        return vista;
    }

    // E-85: en el móvil la ficha va en imágenes, en un desplegable encima de los datos. Sale
    // abierto cuando hay que copiarla. Al tocar una página se amplía y se mueve con el dedo.
    crearVistaMovil(propuesta) {
        const vista = document.createElement("details");
        vista.className = "vista-alta-ficha-movil";
        vista.open = !propuesta.leidos;
        const resumen = document.createElement("summary");
        resumen.textContent = idioma.texto("alta_ficha.vista");
        const paginas = document.createElement("div");
        paginas.className = "paginas-alta-ficha";
        const urls = propuesta.paginas.length
            ? propuesta.paginas.map((pagina) => "data:image/jpeg;base64," + pagina)
            : [URL.createObjectURL(this.archivo)];
        paginas.append(...urls.map((url, indice) => {
            const boton = document.createElement("button");
            boton.type = "button";
            boton.setAttribute("aria-label", idioma.texto("alta_ficha.ampliar", {n: indice + 1}));
            boton.setAttribute("aria-pressed", "false");
            const imagen = document.createElement("img");
            imagen.src = url;
            imagen.alt = "";
            boton.appendChild(imagen);
            boton.onclick = () => {
                const ampliada = paginas.classList.toggle("ampliada");
                paginas.querySelectorAll("button").forEach((otro) => otro.setAttribute("aria-pressed", String(ampliada)));
                boton.scrollIntoView({block: "nearest"});
            };
            return boton;
        }));
        vista.append(resumen, this.parrafo(idioma.texto("alta_ficha.ampliar_ayuda"), "ayuda-alta-ficha"), paginas);
        return vista;
    }

    grupo(titulo, ayuda = null) {
        const grupo = document.createElement("fieldset");
        grupo.className = "grupo-alta-ficha";
        const leyenda = document.createElement("legend");
        leyenda.textContent = titulo;
        grupo.appendChild(leyenda);
        if (ayuda) {
            grupo.appendChild(this.parrafo(ayuda, "ayuda-alta-ficha"));
        }
        return grupo;
    }

    campo(nombre, texto, propiedades, etiquetaControl = "input") {
        const campo = document.createElement("div");
        campo.className = "campo";
        const etiqueta = document.createElement("label");
        const control = document.createElement(etiquetaControl);
        control.id = "alta-" + nombre;
        control.name = nombre;
        Object.entries(propiedades).forEach(([clave, valor]) => {
            if (valor !== undefined) {
                control[clave] = valor;
            }
        });
        etiqueta.htmlFor = control.id;
        etiqueta.textContent = texto;
        campo.append(etiqueta, control);
        return campo;
    }

    opcion(tipo, nombre, valor, texto, marcada, clase, obligatoria = false) {
        const etiqueta = document.createElement("label");
        etiqueta.className = clase;
        const control = document.createElement("input");
        control.type = tipo;
        control.name = nombre;
        control.value = valor;
        control.checked = marcada;
        control.required = obligatoria;
        etiqueta.append(control, " " + texto);
        return etiqueta;
    }

    boton(texto, clase, tipo = "button") {
        const boton = document.createElement("button");
        boton.type = tipo;
        boton.className = "boton " + clase;
        boton.textContent = texto;
        return boton;
    }

    acciones(...botones) {
        const acciones = document.createElement("div");
        acciones.className = "acciones-formulario";
        acciones.append(...botones);
        return acciones;
    }

    parrafo(texto, clase = "") {
        const parrafo = document.createElement("p");
        parrafo.className = clase;
        parrafo.textContent = texto;
        return parrafo;
    }
}
