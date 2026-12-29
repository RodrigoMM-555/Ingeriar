// Funciones comunes de las tablas (E-22): ordenar al pulsar una cabecera y filtrar por una
// columna con un buscador. Las usan las tablas generales (IngeriarTabla) y la vista de
// asistencia de un evento, así se comportan igual.
class IngeriarTablaComun {
    // Posición de una sección en el catálogo, para ordenar por sección en su orden y no por
    // orden alfabético. Se guarda en data-orden de la celda.
    static ordenSeccion(codigo) {
        let orden = [];
        try {
            orden = JSON.parse(document.documentElement.dataset.secciones || "[]")
                .map((seccion) => seccion.codigo);
        } catch (error) {
            orden = [];
        }
        const posicion = orden.indexOf(codigo);
        return String(posicion === -1 ? orden.length : posicion).padStart(3, "0");
    }

    // E-50: el nombre de la sección en una pastilla de su color (el color lo da la clase
    // fila-seccion-<código> de la fila, ver configuracion.js). Vacía la celda antes.
    static pastillaSeccion(celda, nombre) {
        const pastilla = document.createElement("span");
        pastilla.className = "pastilla-seccion";
        pastilla.textContent = nombre;
        celda.replaceChildren(pastilla);
    }

    // Cada cabecera (salvo la de acciones) ordena la tabla al pulsarla, alternando ascendente y
    // descendente. Una celda puede indicar su valor de orden en data-orden (fechas, secciones).
    // Una fila con fila.filaDetalle (E-24) se lleva su fila desplegable.
    static hacerOrdenable(tabla) {
        const cuerpo = tabla.tBodies[0];
        tabla.querySelectorAll("thead th").forEach((th, indice) => {
            if (th.classList.contains("columna-acciones")) {
                return;
            }
            th.classList.add("th-ordenable");
            // La flecha va en su propio elemento para ocultarla al imprimir.
            const flecha = document.createElement("span");
            flecha.className = "flecha-orden";
            flecha.setAttribute("aria-hidden", "true");
            flecha.appendChild(iconos.crear("ordenar"));
            th.appendChild(flecha);
            // E-27: también con el teclado (Tab hasta la cabecera y Intro o espacio); aria-sort
            // dice al lector de pantalla cómo está ordenada.
            th.tabIndex = 0;
            th.onkeydown = (evento) => {
                if (evento.key === "Enter" || evento.key === " ") {
                    evento.preventDefault();
                    th.click();
                }
            };
            let ascendente = true;
            th.onclick = () => {
                tabla.querySelectorAll("thead th[aria-sort]")
                    .forEach((otra) => otra.removeAttribute("aria-sort"));
                th.setAttribute("aria-sort", ascendente ? "ascending" : "descending");
                const filas = Array.from(cuerpo.querySelectorAll(":scope > tr:not(.fila-detalle)"));
                const valor = (fila) => {
                    const celda = fila.children[indice];
                    return celda.dataset.orden ?? celda.textContent;
                };
                filas.sort((a, b) => ascendente
                    ? valor(a).localeCompare(valor(b), idioma.local(), {numeric: true})
                    : valor(b).localeCompare(valor(a), idioma.local(), {numeric: true}));
                filas.forEach((fila) => {
                    cuerpo.appendChild(fila);
                    if (fila.filaDetalle) {
                        cuerpo.appendChild(fila.filaDetalle);
                    }
                });
                ascendente = !ascendente;
            };
        });
    }

    // Selector de columna y buscador. columnas: [[clave, texto visible], …].
    static crearControlesFiltro(columnas) {
        const controles = document.createElement("div");
        controles.className = "controles-filtro";
        const selector = document.createElement("select");
        selector.className = "selector-columna";
        selector.setAttribute("aria-label", idioma.texto("tabla.columna_buscar"));
        columnas.forEach(([clave, texto]) => {
            const opcion = document.createElement("option");
            opcion.value = clave;
            opcion.textContent = texto;
            selector.appendChild(opcion);
        });
        const buscador = document.createElement("input");
        buscador.type = "search";
        buscador.placeholder = idioma.texto("tabla.buscar");
        buscador.className = "buscador-tabla";
        buscador.setAttribute("aria-label", idioma.texto("tabla.buscar_aria"));
        controles.append(selector, buscador);
        return {controles, selector, buscador};
    }

    // Muestra las filas cuya celda de la columna elegida contiene el texto buscado y que
    // cumplen el filtro extra (si lo hay). tablas: [{cuerpo, nombres}], nombres son las claves
    // de las columnas en orden. Devuelve si queda alguna fila visible. Las filas ocultas
    // llevan display:none en línea, que es lo que la exportación omite.
    static filtrarFilas(tablas, columna, texto, filtroExtra = null) {
        const busqueda = texto.toLowerCase().trim();
        let visibles = false;
        tablas.forEach(({cuerpo, nombres}) => {
            // Si la tabla no tiene la columna elegida, no hay coincidencias en ella.
            const indice = nombres.indexOf(columna);
            cuerpo.querySelectorAll(":scope > tr:not(.fila-detalle)").forEach((fila) => {
                const coincide = (busqueda === "" || (indice !== -1 &&
                    fila.children[indice].textContent.toLowerCase().includes(busqueda))) &&
                    (!filtroExtra || filtroExtra(fila));
                fila.style.display = coincide ? "" : "none";
                if (fila.filaDetalle) {
                    fila.filaDetalle.style.display = coincide ? "" : "none";
                }
                visibles = visibles || coincide;
            });
        });
        return visibles;
    }
}

class IngeriarTabla {
    constructor({contenedor = "section", utilidades, formulario, exportacion, documentos}) {
        this.contenedor = typeof contenedor === "string"
            ? document.querySelector(contenedor)
            : contenedor;
        this.utilidades = utilidades;
        this.documentos = documentos;
        this.formulario = formulario;
        this.exportacion = exportacion;
        this.tabla = "";
        // E-24: datos personales del usuario que van en la fila desplegable.
        // Sus nombres visibles salen de «campos» en el fichero de idioma (E-36).
        this.datosPersonales = ["direccion", "codigo_postal", "municipio", "provincia", "DNI"];
    }

    // Permisos de la tabla actual para una operación (el mapa está en utilidades.js).
    permisosTabla(operacion) {
        return this.utilidades.permisosTabla(this.tabla, operacion);
    }

    tieneAlguno(permisos) {
        return permisos.some((permiso) => this.utilidades.tienePermiso(permiso));
    }

    puedeEscribir() {
        return this.tieneAlguno(this.permisosTabla("escritura"));
    }

    cargar(tabla) {
        this.tabla = tabla;
        return this.utilidades.obtenerJson(
            "api/superapi.php?ruta=tabla&tabla=" +
            encodeURIComponent(tabla) +
            // E-87: el monitor ve en «Usuarios» a las familias y al comité.
            (tabla === "usuarios" && !this.utilidades.tienePermiso("usuarios.gestionar") ? "&familias=1" : "")
        ).then((datos) => {
            this.render(datos);
        });
    }

    nombreSeccion(codigo) {
        try {
            const secciones = JSON.parse(
                document.documentElement.dataset.secciones || "[]"
            );
            return secciones.find((seccion) => seccion.codigo === codigo)
                ?.nombre || codigo;
        } catch (error) {
            return codigo;
        }
    }

    render(datos) {
        const registros = datos.registros || [];
        const columnas = datos.columnas || [];
        this.contenedor.className = "vista vista-tabla";
        this.contenedor.innerHTML = "";

        let cabecera = document.createElement("div");
        cabecera.className = "cabecera-tabla";
        let titulo = document.createElement("h2");
        titulo.textContent = this.utilidades.nombreTabla(this.tabla);
        // E-54: además del permiso de configuración, el de exportar. E-96: los educandos los exporta
        // también quien los ve a todos (los monitores).
        if (this.utilidades.tienePermiso("informes.exportar") &&
            (this.utilidades.tienePermiso("configuracion.gestionar") ||
                (this.tabla === "educandos" && this.utilidades.tienePermiso("educandos.ver_todos")))) {
            let exportacion = document.createElement("div");
            exportacion.className = "controles-exportacion";
            let formato = document.createElement("select");
            formato.className = "selector-exportacion";
            formato.setAttribute("aria-label", idioma.texto("tabla.formato_exportacion"));
            [
                ["", idioma.texto("tabla.exportar_como")],
                ["imprimir", idioma.texto("exportacion.imprimir_pdf")],
                ["html", "HTML"],
                ["json", "JSON"],
                ["csv", "CSV"]
            ].forEach(([valor, texto]) => {
                let opcion = document.createElement("option");
                opcion.value = valor;
                opcion.textContent = texto;
                formato.appendChild(opcion);
            });
            let botonExportar = document.createElement("button");
            botonExportar.textContent = idioma.texto("tabla.exportar");
            botonExportar.className = "boton boton-exportar";
            exportacion.append(formato, botonExportar);
            this.exportacion.conectarControles(formato, botonExportar);
            cabecera.append(titulo, exportacion);
        } else {
            cabecera.appendChild(titulo);
        }
        this.contenedor.appendChild(cabecera);

        let filtros = document.createElement("div");
        filtros.className = "filtros-tabla";
        const botonesCrear = [];
        let nuevo = document.createElement("button");
        nuevo.textContent = idioma.texto("tabla.nuevo");
        nuevo.className = "boton boton-crear";
        nuevo.onclick = () => this.formulario.mostrar(
            null,
            datos.primaryKey
        );
        // Solo se ofrece crear a quien puede escribir en la tabla. E-93: a los demás no se les pone
        // el botón; con «hidden» se seguía viendo en el móvil.
        if (this.tieneAlguno(this.permisosTabla("creacion"))) {
            botonesCrear.push(nuevo);
        }
        // E-84: un educando nuevo se puede crear con su ficha de inscripción, con las cuentas de su familia.
        if (this.tabla === "educandos" && this.altaFicha?.puede()) {
            const conFicha = document.createElement("button");
            conFicha.type = "button";
            conFicha.className = "boton boton-crear";
            conFicha.textContent = idioma.texto("alta_ficha.boton");
            conFicha.onclick = () => this.altaFicha.abrir();
            botonesCrear.unshift(conFicha);
        }

        if (registros.length === 0) {
            filtros.append(...botonesCrear);
            this.contenedor.appendChild(filtros);
            let mensaje = document.createElement("p");
            mensaje.className = "sin-datos";
            mensaje.textContent = idioma.texto("tabla.sin_registros");
            this.contenedor.appendChild(mensaje);
            return;
        }

        let nombres = Object.keys(registros[0]).filter((nombre) =>
            (nombre !== "id" || this.utilidades.tienePermiso("configuracion.gestionar")) &&
            !(this.tabla === "facturas" &&
                ["responsable_id", "imagen_factura"].includes(nombre)) &&
            !(this.tabla === "usuarios" &&
                ["roles_codigos", "rol_basico", "puede_tener_facturas", "educandos_vinculados",
                    ...this.datosPersonales].includes(nombre)) &&
            // E-24: la edad se muestra junto a la fecha de nacimiento, no en su columna.
            // E-27: los usuarios relacionados van en la fila desplegable «▸ Datos».
            // E-20: los permisos van en sus cuatro columnas propias, después de las demás.
            !(this.tabla === "educandos" && ["edad", "relacionados", "permisos"].includes(nombre))
        );
        if (this.tabla === "registro_accesos") {
            nombres = ["fecha", "id_usuario", "accion", "recurso", "id_educando", "detalle", "ip"];
        }
        // El filtro va por nombre de columna: las tablas de educandos activos y de bajas no
        // tienen las mismas columnas.
        const {controles: controlesFiltro, selector, buscador} = IngeriarTablaComun.crearControlesFiltro(
            nombres.map((nombre) => [nombre, this.utilidades.nombreCampo(nombre)])
        );
        filtros.append(controlesFiltro, ...botonesCrear);
        this.contenedor.appendChild(filtros);

        let tablas = [];
        if (this.tabla === "educandos") {
            // Activos y dados de baja en tablas separadas. La fecha de baja
            // solo tiene sentido en la segunda.
            const activos = registros.filter((registro) => !registro.fecha_baja);
            const bajas = registros.filter((registro) => registro.fecha_baja);
            const nombresActivos = nombres.filter((nombre) => nombre !== "fecha_baja");

            let tablaActivos = this.crearTabla(activos, nombresActivos, datos);
            tablaActivos.elemento.setAttribute("aria-label", idioma.texto("tabla.educandos_activos"));
            this.contenedor.appendChild(tablaActivos.elemento);
            tablas.push(tablaActivos);

            if (bajas.length > 0) {
                // Plegada por defecto. Mientras esté plegada no se exporta.
                let plegable = document.createElement("details");
                plegable.className = "tabla-plegable";
                let resumen = document.createElement("summary");
                resumen.textContent = idioma.texto("tabla.educandos_baja_contador", {n: bajas.length});
                let tablaBajas = this.crearTabla(bajas, nombres, datos);
                tablaBajas.elemento.setAttribute("aria-label", idioma.texto("tabla.educandos_baja"));
                plegable.append(resumen, tablaBajas.elemento);
                this.contenedor.appendChild(plegable);
                tablas.push(tablaBajas);
            }
        } else {
            let unica = this.crearTabla(registros, nombres, datos);
            this.contenedor.appendChild(unica.elemento);
            tablas.push(unica);
        }
        this.configurarFiltros(selector, buscador, tablas);
    }

    // Construye una tabla con cabecera ordenable, filas y botones de acción.
    // Devuelve el elemento, su cuerpo y las columnas que muestra.
    crearTabla(registros, nombres, datos) {
        let tabla = document.createElement("table");
        let cabeceraTabla = document.createElement("thead");
        let filaCabecera = document.createElement("tr");
        let cuerpo = document.createElement("tbody");

        nombres.forEach((nombre) => {
            let th = document.createElement("th");
            th.textContent = this.utilidades.nombreCampo(nombre);
            if (this.tabla === "registro_accesos" && nombre === "id_usuario") {
                // E-94: el correo va debajo del nombre, pero en CSV y JSON es otra columna.
                th.dataset.columnaAparte = this.utilidades.nombreCampo("email");
            }
            filaCabecera.appendChild(th);
        });

        // E-20: una columna por permiso (WhatsApp, volver solo, vehículo e imagen).
        const permisos = this.tabla === "educandos"
            ? Object.entries(datos.permisos_educando || {})
            : [];
        permisos.forEach(([, texto]) => {
            const th = document.createElement("th");
            th.className = "columna-permiso";
            th.textContent = texto;
            filaCabecera.appendChild(th);
        });

        // E-36: la columna de botones se marca con «no-exportar»: la exportación mira la clase
        // y no el texto «Acciones», que cambia con el idioma.
        let acciones = document.createElement("th");
        acciones.className = "columna-acciones no-exportar";
        acciones.textContent = idioma.texto("tabla.acciones");
        // E-93: el registro de accesos solo se lee: sin columna de botones.
        const conAcciones = this.tabla !== "registro_accesos";
        if (conAcciones) {
            filaCabecera.appendChild(acciones);
        } else {
            tabla.className = "tabla-registro";
        }
        cabeceraTabla.appendChild(filaCabecera);
        tabla.append(cabeceraTabla, cuerpo);

        registros.forEach((registro) => {
            let fila = document.createElement("tr");
            if (this.tabla === "educandos" && registro.seccion) {
                fila.className = "fila-seccion-" + registro.seccion;
            }
            if (this.tabla === "educandos" && registro.fecha_baja) {
                // Educando dado de baja: se conserva hasta que vence el plazo.
                fila.classList.add("fila-baja");
                fila.title = idioma.texto("tabla.dado_de_baja", {fecha: registro.fecha_baja});
            }
            nombres.forEach((nombre, indice) => {
                let celda = document.createElement("td");
                celda.textContent = registro[nombre] ?? "";
                if (this.tabla === "facturas" && nombre === "categoria") {
                    try {
                        const categorias = JSON.parse(
                            document.documentElement.dataset.categoriasFactura || "[]"
                        );
                        celda.textContent = categorias.find(
                            (categoria) => categoria.codigo === registro[nombre]
                        )?.nombre || registro[nombre] || "";
                    } catch (error) {
                        celda.textContent = registro[nombre] ?? "";
                    }
                }
                const columnaDestacada = this.utilidades.tienePermiso("educandos.ver_todos")
                    ? 1
                    : 0;
                if (this.tabla === "educandos" &&
                    indice === columnaDestacada) {
                    celda.classList.add("celda-destacada");
                }
                if (nombre === "seccion" && registro.seccion) {
                    celda.classList.add("celda-seccion");
                    IngeriarTablaComun.pastillaSeccion(celda, this.nombreSeccion(registro.seccion));
                    // Se ordena en el orden del catálogo de secciones.
                    celda.dataset.orden = IngeriarTablaComun.ordenSeccion(registro.seccion);
                }
                if (this.tabla === "educandos" && nombre === "naz" && registro.naz) {
                    this.mostrarFechaNacimiento(celda, registro);
                }
                if (this.tabla === "registro_accesos") {
                    this.mostrarRegistro(celda, nombre, registro);
                }
                fila.appendChild(celda);
            });
            if (!conAcciones) {
                cuerpo.appendChild(fila);
                return;
            }
            permisos.forEach(([codigo, texto]) => {
                fila.appendChild(this.crearCeldaPermiso(registro.permisos?.[codigo], texto));
            });

            let celdaAcciones = document.createElement("td");
            celdaAcciones.className = "acciones no-exportar";
            // E-24: el DNI y el domicilio del usuario van en una fila desplegable. El servidor
            // solo los envía a quien gestiona usuarios.
            const conPersonales = this.datosPersonales.some((campo) => campo in registro);
            if (this.tabla === "usuarios" && (conPersonales || Array.isArray(registro.educandos_vinculados))) {
                const contenido = document.createElement("div");
                if (conPersonales) {
                    contenido.appendChild(this.crearDatosPersonales(registro));
                }
                // E-27: debajo, los educandos relacionados y su relación.
                if (Array.isArray(registro.educandos_vinculados)) {
                    contenido.appendChild(this.crearListaRelacionados(
                        registro.educandos_vinculados.map((vinculado) => ({
                            nombre: vinculado.baja
                                ? idioma.texto("tabla.nombre_baja", {nombre: vinculado.nombre})
                                : vinculado.nombre,
                            relacion: vinculado.relacion
                        })),
                        idioma.texto("tabla.educandos_relacionados"),
                        idioma.texto("tabla.ningun_educando")
                    ));
                }
                fila.filaDetalle = this.crearFilaDetalle(contenido, nombres.length + permisos.length + 1);
                celdaAcciones.appendChild(this.crearBotonDetalle(fila.filaDetalle));
            }
            // E-27: los educandos tienen también fila desplegable con los usuarios relacionados
            // (más adelante, otros datos como los permisos). El servidor solo envía
            // «relacionados» a quien puede verlos.
            if (this.tabla === "educandos" && Array.isArray(registro.relacionados)) {
                fila.filaDetalle = this.crearFilaDetalle(
                    this.crearListaRelacionados(registro.relacionados), nombres.length + permisos.length + 1
                );
                celdaAcciones.appendChild(this.crearBotonDetalle(fila.filaDetalle));
            }
            if (this.tabla === "educandos") {
                // E-27: botón pequeño con icono en lugar de «Ver documentación».
                let info = document.createElement("button");
                info.type = "button";
                info.className = "boton-icono icono-documentacion";
                info.title = idioma.texto("tabla.ver_documentacion");
                info.setAttribute("aria-label", idioma.texto("tabla.ver_documentacion_de", {
                    nombre: registro.nombre + " " + registro.apellidos
                }));
                if (this.documentos) {
                    info.appendChild(this.documentos.icono("documentacion"));
                } else {
                    info.textContent = idioma.texto("tabla.docs");
                }
                info.onclick = () => this.mostrarDocumentosEducando(registro);
                celdaAcciones.appendChild(info);
            }
            if (!this.puedeEscribir()) {
                fila.appendChild(celdaAcciones);
                cuerpo.appendChild(fila);
                if (fila.filaDetalle) {
                    cuerpo.appendChild(fila.filaDetalle);
                }
                return;
            }
            let editar = document.createElement("button");
            editar.textContent = idioma.texto("comun.editar");
            editar.className = "boton boton-editar";
            editar.onclick = () => this.formulario.mostrar(
                registro,
                datos.primaryKey
            );
            // E-39: borrar (o dar de baja, en educandos) está dentro del formulario de edición.
            celdaAcciones.append(editar);
            fila.appendChild(celdaAcciones);
            cuerpo.appendChild(fila);
            if (fila.filaDetalle) {
                cuerpo.appendChild(fila.filaDetalle);
            }
        });

        tabla.classList.add("vista-superficie");
        IngeriarTablaComun.hacerOrdenable(tabla);
        return {elemento: tabla, cuerpo, nombres};
    }

    // E-20: ✓ (sí), ✗ (no) o — (sin datos). Al pasar el ratón, de qué documento sale y cuándo
    // se revisó. El símbolo es lo que se exporta; el lector de pantalla lee «Sí», «No»…
    crearCeldaPermiso(permiso, nombre) {
        const celda = document.createElement("td");
        const valor = permiso?.concedido;
        const clave = valor === true ? "si" : (valor === false ? "no" : "sin-datos");
        const texto = {
            si: idioma.texto("comun.si"),
            no: idioma.texto("comun.no"),
            "sin-datos": idioma.texto("tabla.permiso_sin_datos")
        }[clave];
        celda.className = "celda-permiso permiso-" + clave;
        const simbolo = document.createElement("span");
        simbolo.setAttribute("role", "img");
        simbolo.setAttribute("aria-label", idioma.texto("tabla.permiso_aria", {permiso: nombre, valor: texto}));
        simbolo.textContent = {si: "✓", no: "✗", "sin-datos": "—"}[clave];
        celda.appendChild(simbolo);
        celda.title = valor === true || valor === false
            ? idioma.texto("tabla.permiso_detalle", {
                valor: texto,
                documento: permiso.documento || idioma.texto("tabla.documento"),
                fecha: idioma.fecha(permiso.fecha)
            })
            : idioma.texto("tabla.permiso_sin_revisar");
        return celda;
    }

    // E-93: el registro de accesos, con nombres en lugar de números y códigos. De una cuenta
    // borrada solo queda su correo.
    mostrarRegistro(celda, nombre, registro) {
        if (nombre === "fecha") {
            celda.dataset.orden = registro.fecha;
            celda.className = "celda-fecha";
            celda.textContent = idioma.fechaHora(registro.fecha, {
                day: "2-digit", month: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit"
            });
        } else if (nombre === "id_usuario") {
            const correo = document.createElement("small");
            correo.className = "correo-registro";
            correo.dataset.aparte = "";
            correo.textContent = registro.usuario_email;
            celda.replaceChildren(registro.usuario_nombre
                || idioma.texto(registro.usuario_email ? "registro.cuenta_borrada" : "registro.sin_cuenta"), " ", correo);
        } else if (nombre === "accion" || nombre === "recurso") {
            celda.textContent = idioma.textoOpcional("registro." + nombre + "." + registro[nombre],
                this.utilidades.capitalizar(String(registro[nombre]).replaceAll("_", " ")));
        } else if (nombre === "id_educando" && registro.id_educando) {
            celda.textContent = registro.educando_nombre || registro.id_educando;
        } else if (nombre === "detalle") {
            celda.textContent = registro.detalle_legible ?? "";
        }
    }

    // E-24: «12/03/2014 (12 años)». La edad la calcula el servidor a la fecha de hoy.
    mostrarFechaNacimiento(celda, registro) {
        celda.dataset.orden = registro.naz;
        celda.textContent = idioma.fecha(registro.naz, {day: "2-digit", month: "2-digit", year: "numeric"});
        if (registro.edad !== null && registro.edad !== undefined) {
            const edad = document.createElement("small");
            edad.className = "edad-educando";
            edad.textContent = " " + idioma.texto("tabla.edad", {n: registro.edad});
            celda.appendChild(edad);
        }
    }

    // Botón que abre y cierra la fila de detalle de un usuario. E-50: la flecha es un icono
    // que gira con aria-expanded (CSS).
    crearBotonDetalle(filaDetalle) {
        const boton = document.createElement("button");
        boton.type = "button";
        boton.className = "boton boton-detalle";
        const texto = document.createElement("span");
        texto.textContent = idioma.texto("tabla.datos");
        boton.append(iconos.crear("siguiente"), texto);
        boton.setAttribute("aria-expanded", "false");
        boton.onclick = () => {
            filaDetalle.hidden = !filaDetalle.hidden;
            boton.setAttribute("aria-expanded", String(!filaDetalle.hidden));
        };
        return boton;
    }

    // Fila oculta que ocupa todo el ancho de la tabla y muestra el contenido que se le pase.
    crearFilaDetalle(contenido, columnas) {
        const fila = document.createElement("tr");
        fila.className = "fila-detalle";
        fila.hidden = true;
        const celda = document.createElement("td");
        celda.colSpan = columnas;
        celda.appendChild(contenido);
        fila.appendChild(celda);
        return fila;
    }

    // E-24: DNI y domicilio de un usuario.
    crearDatosPersonales(registro) {
        const lista = document.createElement("dl");
        lista.className = "datos-detalle";
        this.datosPersonales.forEach((campo) => {
            const termino = document.createElement("dt");
            termino.textContent = this.utilidades.nombreCampo(campo);
            const valor = document.createElement("dd");
            valor.textContent = registro[campo] || "—";
            lista.append(termino, valor);
        });
        return lista;
    }

    // E-27: personas relacionadas y su relación (madre, padre, tutor legal). Sirve para los
    // usuarios de un educando y para los educandos de un usuario.
    crearListaRelacionados(relacionados, textoTitulo = idioma.texto("tabla.usuarios_relacionados"),
        textoVacio = idioma.texto("tabla.ningun_usuario")) {
        const bloque = document.createElement("div");
        bloque.className = "detalle-relacionados";
        const titulo = document.createElement("h4");
        titulo.textContent = textoTitulo;
        bloque.appendChild(titulo);
        if (relacionados.length === 0) {
            const vacio = document.createElement("p");
            vacio.textContent = textoVacio;
            bloque.appendChild(vacio);
            return bloque;
        }
        const lista = document.createElement("dl");
        lista.className = "lista-relacionados";
        // E-32: en educandos, también el email y el teléfono de cada familia (enlaces para
        // escribir o llamar). Todas las filas llevan las cuatro columnas para quedar alineadas.
        const conContacto = relacionados.some((relacionado) => "email" in relacionado);
        lista.classList.toggle("con-contacto", conContacto);
        const contacto = (valor, prefijo) => {
            const celda = document.createElement("dd");
            if (valor) {
                const enlace = document.createElement("a");
                enlace.href = prefijo + valor;
                enlace.textContent = valor;
                celda.appendChild(enlace);
            } else {
                celda.textContent = "—";
            }
            return celda;
        };
        relacionados.forEach((relacionado) => {
            const nombre = document.createElement("dt");
            nombre.textContent = relacionado.nombre;
            const relacion = document.createElement("dd");
            relacion.textContent = idioma.textoOpcional("relaciones." + relacionado.relacion,
                idioma.texto("relaciones.sin_indicar"));
            lista.append(nombre, relacion);
            if (conContacto) {
                lista.append(contacto(relacionado.email, "mailto:"), contacto(relacionado.telefono, "tel:"));
            }
        });
        bloque.appendChild(lista);
        return bloque;
    }

    // E-48: «alCerrar» (la ficha móvil) sustituye a recargar la tabla al cerrar la ventana.
    mostrarDocumentosEducando(educando, {alCerrar = null} = {}) {
        return this.documentos.datos.deEventos(educando.id).then((documentos) => {
            if (alCerrar) {
                this.formulario.alCerrar = alCerrar;
            }
            const modal = document.querySelector("#modal-formulario");
            const contenedor = document.querySelector("#contenedor-formulario");
            contenedor.replaceChildren();
            this.utilidades.vaciarColaMiniaturas();
            // Dos pestañas: fichas de inscripción (E-14) y circulares de actividades.
            const pestanas = document.createElement("div");
            pestanas.className = "pestanas-documentos";
            pestanas.setAttribute("role", "tablist");
            const panelFichas = document.createElement("div");
            const rejilla = document.createElement("div");
            rejilla.className = "rejilla-documentos";
            const paneles = [];
            const crearPestana = (texto, panel) => {
                const boton = document.createElement("button");
                boton.type = "button";
                boton.setAttribute("role", "tab");
                boton.textContent = texto;
                panel.setAttribute("role", "tabpanel");
                paneles.push([boton, panel]);
                boton.onclick = () => paneles.forEach(([otro, otroPanel]) => {
                    const activo = otro === boton;
                    otro.className = "boton " + (activo ? "boton-crear" : "boton-cancelar");
                    otro.setAttribute("aria-selected", String(activo));
                    otroPanel.hidden = !activo;
                });
                pestanas.appendChild(boton);
                return boton;
            };
            const pestanaFichas = this.documentos ? crearPestana(idioma.texto("tabla.fichas"), panelFichas) : null;
            const pestanaCirculares = crearPestana(idioma.texto("tabla.actividades", {n: documentos.length}), rejilla);
            // El título y las pestañas forman la cabecera fija de la ventana (E-27).
            contenedor.append(
                this.utilidades.crearCabeceraModal(
                    idioma.texto("tabla.documentacion_de", {nombre: educando.nombre + " " + educando.apellidos}),
                    pestanas
                ),
                panelFichas,
                rejilla
            );
            if (this.documentos) {
                panelFichas.appendChild(this.documentos.crearBloqueInscripcion(educando, (resumen) => {
                    pestanaFichas.textContent = idioma.texto("tabla.fichas_resumen", {resumen});
                }, () => {
                    // E-20: si se han guardado permisos, la tabla se recarga al cerrar la ventana.
                    this.formulario.alCerrar = alCerrar || (() => this.cargar(this.tabla));
                }));
            }
            (pestanaFichas || pestanaCirculares).click();
            if (!documentos.length) {
                const mensaje = document.createElement("p");
                mensaje.textContent = idioma.texto("tabla.sin_actividades");
                rejilla.appendChild(mensaje);
            }
            documentos.forEach((documento) => {
                const fila = document.createElement("article");
                fila.className = "documento-circular vista-superficie";
                const vista = document.createElement("div");
                vista.className = "documento-vista";
                // E-21: circulares de participación y autorizaciones de ausencia.
                const esAusencia = documento.tipo === "ausencia";
                const enlace = document.createElement("a");
                enlace.href = "api/archivo.php?tipo=" + (esAusencia ? "ausencia" : "entrega") + "&evento=" +
                    documento.evento_id + "&educando=" + educando.id;
                enlace.target = "_blank";
                enlace.rel = "noopener";
                enlace.textContent = idioma.texto(esAusencia ? "tabla.ausencia" : "tabla.circular", {
                    evento: documento.evento,
                    fecha: documento.fecha_inicio.substring(0, 10)
                });
                enlace.className = "documento-enlace";
                fila.append(vista, enlace);
                rejilla.appendChild(fila);
                this.crearVistaPrevia(
                    enlace.href.replace(/tipo=(entrega|ausencia)/, esAusencia ? "tipo=preview_ausencia" : "tipo=preview"),
                    vista
                );
            });
            modal.hidden = false;
            document.body.classList.add("modal-abierto");
        });
    }

    // Vista previa de una circular: la misma cola y los mismos trabajadores que las
    // miniaturas de la galería (los PDF llegan ya convertidos en imagen desde el servidor).
    crearVistaPrevia(url, contenedor) {
        contenedor.textContent = idioma.texto("comun.cargando");
        this.utilidades.encolarMiniatura(url, contenedor, idioma.texto("tabla.vista_previa"),
            idioma.texto("tabla.vista_previa_no"));
    }

    configurarFiltros(selector, buscador, tablas) {
        let mensaje = document.createElement("p");
        mensaje.className = "sin-datos";
        mensaje.textContent = idioma.texto("tabla.sin_coincidencias");
        mensaje.style.display = "none";
        this.contenedor.appendChild(mensaje);

        let filtrar = () => {
            const visibles = IngeriarTablaComun.filtrarFilas(tablas, selector.value, buscador.value);
            mensaje.style.display = visibles ? "none" : "";
        };
        buscador.addEventListener("input", filtrar);
        selector.addEventListener("change", filtrar);
    }

}
