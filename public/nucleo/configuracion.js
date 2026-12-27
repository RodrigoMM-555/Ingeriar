class IngeriarConfiguracion {
    // Orden por defecto del menú lateral (claves de codigo.js: vistas y tablas). Se cambia
    // desde Configuración → «Menú de navegación»; lo que no esté aquí sale al final.
    static ORDEN_MENU_PREDETERMINADO = [
        "dashboard", "calendario", "galeria", "educandos", "documentacion", "usuarios",
        "inventario", "facturas", "registro_accesos", "reunion", "puntos", "actas"
    ];

    // E-76: grupos del índice, en su orden, con su icono. Los nombres son configuracion.grupo_<clave>.
    static GRUPOS = {
        cuenta: "usuarios",
        grupo: "inicio",
        personas: "educandos",
        reuniones: "reunion",
        documentos: "actas",
        privacidad: "galeria",
        datos: "registro"
    };

    constructor({utilidades, nombre = "#nombre", menu = "#menu-usuario"}) {
        this.utilidades = utilidades;
        this.nombre = nombre;
        // E-47: menú del usuario, donde va la opción «Configuración».
        this.menu = menu;
        // Grupo que se está viendo.
        this.grupo = null;
        // En el móvil, cómo se abre un grupo para que Atrás vuelva al índice (lo pone codigo.js).
        this.abrirCapa = null;
    }

    cargar() {
        return this.utilidades.obtenerJson(
            "api/superapi.php?ruta=configuracion"
        ).then((datos) => {
            document.querySelector(this.nombre).textContent =
                datos.nombre_grupo || idioma.texto("configuracion.nombre_grupo");
            document.title = "Ingeriar | " +
                (datos.nombre_grupo || "Ingeriar");
            this.aplicarConfiguracion(datos);
            return datos;
        });
    }

    // E-82: el tema que ha elegido el usuario o, si no ha elegido, el del grupo.
    aplicarTema() {
        const elegido = typeof usuarioActual !== "undefined" ? usuarioActual?.tema : null;
        tema.aplicar(elegido || (this.configuracionActual?.modo_oscuro ? "oscuro" : "claro"));
    }

    aplicarConfiguracion(configuracion) {
        this.configuracionActual = configuracion;
        this.actualizarApartadosReunion?.();
        document.documentElement.style.setProperty(
            "--color_corporativo",
            configuracion.color || "#8b0000"
        );
        document.documentElement.style.setProperty(
            "--color_secundario",
            configuracion.color_secundario || "#000000"
        );
        this.aplicarTema();
        // E-34: franjas diagonales de la pañoleta en el borde inferior de la cabecera.
        document.documentElement.style.setProperty(
            "--franjas-panoleta",
            this.franjasPanoleta(configuracion.colores_panoleta)
        );
        document.documentElement.dataset.nombresTiposEvento = JSON.stringify(
            Object.fromEntries((configuracion.catalogos?.tipos_evento || [])
                .map((tipo) => [tipo.codigo, tipo.nombre]))
        );
        // E-18: el catálogo completo de tipos (horario y plazos para el formulario de eventos).
        document.documentElement.dataset.tiposEvento = JSON.stringify(
            configuracion.catalogos?.tipos_evento || []
        );
        document.documentElement.dataset.secciones = JSON.stringify(
            configuracion.catalogos?.secciones || []
        );
        document.documentElement.dataset.categoriasFactura = JSON.stringify(
            configuracion.catalogos?.categorias_factura || []
        );
        document.documentElement.dataset.contrasenaMinima =
            String(configuracion.contrasena_longitud_minima || 8);
        // E-61: para reducir en el móvil las fotos que no quepan (foto.js).
        document.documentElement.dataset.tamanoMaximoMb =
            String(configuracion.tamano_maximo_archivos_mb || 10);
        this.aplicarColoresCatalogos(configuracion.catalogos || {});
        const logo = document.querySelector("#logo-grupo");
        if (logo) {
            logo.hidden = !configuracion.logo_archivo;
            logo.src = configuracion.logo_archivo
                ? "api/superapi.php?ruta=configuracion_logo"
                : "";
        }
    }

    // Colores de secciones y de tipos de evento (calendario).
    // E-50: la sección ya no pinta el fondo de la fila: da --color-seccion (franja y pastilla) y
    // --color-texto-seccion, blanco u oscuro según cuál se lea mejor sobre ese color.
    // Los colores llegan validados del servidor (#rrggbb); los códigos se escapan.
    aplicarColoresCatalogos(catalogos) {
        let estilo = document.querySelector("#colores-catalogos");
        if (!estilo) {
            estilo = document.createElement("style");
            estilo.id = "colores-catalogos";
            document.head.appendChild(estilo);
        }
        const color = (valor) => /^#[0-9a-fA-F]{6}$/.test(valor || "") ? valor : null;
        const reglas = [];
        (catalogos.secciones || []).forEach((seccion) => {
            if (color(seccion.color)) {
                reglas.push(".fila-seccion-" + CSS.escape(seccion.codigo) + ",.color-seccion-" +
                    CSS.escape(seccion.codigo) + "{--color-seccion:" + seccion.color + ";--color-texto-seccion:" +
                    IngeriarConfiguracion.textoSobre(seccion.color) + ";}");
            }
        });
        (catalogos.tipos_evento || []).forEach((tipo) => {
            if (color(tipo.color)) {
                const clase = "." + this.utilidades.claseTipoEvento(tipo.codigo);
                reglas.push(clase + "," + ".detalle-evento" + clase + "{--color-evento:" + tipo.color + ";}");
            }
        });
        estilo.textContent = reglas.join("\n");
    }

    // E-50: color del texto sobre un fondo #rrggbb: blanco si llega a 4,5:1 (WCAG AA), si no,
    // casi negro. Luminancia relativa de WCAG 2.
    static textoSobre(fondo) {
        const canal = (inicio) => {
            const valor = parseInt(fondo.slice(inicio, inicio + 2), 16) / 255;
            return valor <= 0.03928 ? valor / 12.92 : Math.pow((valor + 0.055) / 1.055, 2.4);
        };
        const luminancia = 0.2126 * canal(1) + 0.7152 * canal(3) + 0.0722 * canal(5);
        return 1.05 / (luminancia + 0.05) >= 4.5 ? "#ffffff" : "#1d1d1b";
    }

    // ¿Algún apartado tiene cambios sin guardar? (para avisar al salir de Configuración)
    hayCambiosSinGuardar() {
        return Boolean(document.querySelector(".vista-configuracion [data-cambios]"));
    }

    // E-47: «Configuración» es la primera opción del menú del usuario (antes, un botón ⚙ en la
    // cabecera). E-52: la ven todos, porque tiene «Mis preferencias»; el resto de apartados
    // solo aparece con configuracion.gestionar.
    crearBoton() {
        const boton = document.createElement("button");
        boton.type = "button";
        boton.className = "opcion-configuracion";
        boton.textContent = idioma.texto("configuracion.abrir");
        boton.onclick = () => this.mostrar().catch((error) => {
            const seccion = document.querySelector("main > section");
            if (seccion) {
                seccion.className = "vista vista-configuracion";
                seccion.textContent =
                    idioma.texto("configuracion.error_cargar", {error: error.message});
            }
        });
        document.querySelector(this.menu).prepend(boton);
    }

    // Cada apartado es una caja con su propio botón Guardar (E-18). Las acciones (copias,
    // datos vencidos…) tienen sus botones dentro de su caja.
    mostrar() {
        return this.utilidades.obtenerJson(
            "api/superapi.php?ruta=configuracion"
        ).then((configuracion) => {
            this.configuracionActual = configuracion;
            let seccion = document.querySelector("main > section");
            if (!seccion) {
                throw new Error(idioma.texto("configuracion.sin_contenedor"));
            }
            seccion.className = "vista vista-configuracion";
            seccion.innerHTML = "";

            let titulo = document.createElement("h2");
            titulo.textContent = idioma.texto("configuracion.titulo");
            seccion.appendChild(titulo);
            // E-76: las cajas de cada grupo del índice, [caja, …].
            const grupos = Object.fromEntries(Object.keys(IngeriarConfiguracion.GRUPOS).map((grupo) => [grupo, []]));
            grupos.cuenta.push(this.crearApartadoPreferencias(configuracion));
            // E-36 (parte 2): el idioma de la cuenta, también para los tutores.
            grupos.cuenta.push(this.crearApartadoIdioma(configuracion));
            grupos.cuenta.push(this.crearApartadoTema(configuracion));
            // E-19: qué avisos recibe y las notificaciones de este dispositivo.
            if (this.avisos) {
                grupos.cuenta.push(this.avisos.crearApartadoPreferencias(this));
            }
            // Lo demás es la configuración del grupo: el servidor también exige el permiso al guardar.
            if (!this.utilidades.tienePermiso("configuracion.gestionar")) {
                seccion.append(...grupos.cuenta);
                return;
            }

            // [apartado, [[campo, tipo], …], grupo]: los textos son configuracion.apartado_<apartado>
            // y configuracion.campo_<campo> en el fichero de idioma.
            const apartados = [
                ["identidad", [["nombre_grupo", "text"], ["logo_archivo", "file"], ["idioma", "select"]], "grupo"],
                ["apariencia", [
                    ["color", "color"], ["color_secundario", "color"],
                    ["modo_oscuro", "checkbox"], ["colores_panoleta", "colores"]
                ], "grupo"],
                ["informacion", [
                    ["cif", "text"], ["direccion", "text"], ["municipio", "text"],
                    ["provincia", "text"], ["telefono", "tel"], ["correo", "email"],
                    ["coordinador", "text"]
                ], "grupo"],
                ["usuarios", [["formato_nombre", "select"], ["mostrar_educandos_sin_seccion", "checkbox"]], "personas"],
                // E-62: apagado de fábrica; encendido, sale el bloque «Reuniones» del menú.
                ["reuniones", [["reuniones_activas", "checkbox"], ["reuniones_dia", "select"],
                    ["reuniones_hora", "time"], ["reuniones_lugar", "text"]], "reuniones"],
                ["archivos", [["tamano_maximo_archivos_mb", "number"], ["formatos_entrega", "text"]], "documentos"],
                ["seguridad", [["contrasena_longitud_minima", "number"], ["sesion_inactividad_minutos", "number"]], "personas"],
                ["conservacion", [["plazo_conservacion_anos", "number"]], "datos"],
                ["privacidad", [
                    ["privacidad_responsable", "text"], ["privacidad_contacto_responsable", "text"],
                    ["privacidad_contacto_grupo", "text"], ["privacidad_alojamiento", "text"]
                ], "privacidad"]
            ];
            apartados.forEach(([apartado, campos, grupo]) => {
                grupos[grupo].push(this.crearApartadoGeneral(
                    idioma.texto("configuracion.apartado_" + apartado),
                    campos.map(([clave, tipo]) => [clave, idioma.texto("configuracion.campo_" + clave), tipo]),
                    configuracion
                ));
            });
            grupos.reuniones.push(this.crearBloqueApartadosReunion());
            grupos.grupo.push(this.crearApartadoMenu(configuracion.orden_menu));
            // Cada bloque solo aparece con su permiso; el servidor lo vuelve a comprobar.
            if (this.utilidades.tienePermiso("roles.gestionar")) {
                grupos.personas.push(this.crearBloqueRoles());
            }
            // Documentos base y plantillas (E-14); el formulario ya exige configuracion.gestionar.
            grupos.documentos.push(
                new IngeriarDocumentos({utilidades: this.utilidades}).crearBloquePlantillas(),
                this.crearApartadoListas(configuracion.catalogos || {
                    tipos_evento: [], secciones: [], categorias_factura: []
                })
            );
            grupos.privacidad.push(this.crearBloquePolitica(), this.crearBloqueAlbum());
            if (this.utilidades.tienePermiso("conservacion.gestionar")) {
                grupos.datos.push(this.crearBloqueVencidos(), this.crearBloqueRondasVencidas());
            }
            if (this.utilidades.tienePermiso("copia.descargar")) {
                grupos.datos.push(this.crearBloqueCopiasSeguridad(), this.crearBloqueCopia());
            }
            grupos.datos.push(this.crearBloqueInstalacion());
            seccion.appendChild(this.crearGrupos(grupos));
        });
    }

    // E-76: el índice y las cajas, un grupo a la vez. Los demás siguen en la página, escondidos: así no se
    // pierde lo que esté sin guardar. En el móvil sale primero el índice y al pulsar se entra en el grupo.
    crearGrupos(grupos) {
        const crear = (etiqueta, clase, texto = "") => {
            const elemento = document.createElement(etiqueta);
            elemento.className = clase;
            elemento.textContent = texto;
            return elemento;
        };
        const columnas = crear("div", "columnas-configuracion");
        const indice = crear("div", "indice-configuracion");
        indice.setAttribute("role", "navigation");
        indice.setAttribute("aria-label", idioma.texto("configuracion.indice"));
        const contenido = crear("div", "contenido-configuracion");
        const piezas = Object.entries(grupos).map(([clave, cajas]) => {
            const nombre = idioma.texto("configuracion.grupo_" + clave);
            const boton = crear("button", "fila-configuracion");
            boton.type = "button";
            boton.dataset.grupo = clave;
            // El punto se ve; quien no lo ve, lo lee.
            const aviso = crear("span", "sin-guardar-configuracion");
            aviso.appendChild(crear("span", "solo-lectores", idioma.texto("comun.cambios_sin_guardar")));
            aviso.hidden = true;
            boton.append(iconos.crear(IngeriarConfiguracion.GRUPOS[clave]), crear("span", "", nombre), aviso);
            const zona = crear("div", "grupo-configuracion");
            const titulo = crear("h3", "titulo-grupo-configuracion", nombre);
            titulo.tabIndex = -1;
            zona.append(titulo, ...cajas);
            indice.appendChild(boton);
            contenido.appendChild(zona);
            return {clave, boton, aviso, zona, titulo};
        });
        const arriba = () => {
            // Según el tamaño de la pantalla se desplaza una cosa u otra.
            [columnas.closest("section"), document.querySelector("main"), document.documentElement]
                .forEach((zona) => zona && (zona.scrollTop = 0));
        };
        const ver = (clave) => {
            this.grupo = clave;
            piezas.forEach((pieza) => {
                pieza.zona.hidden = pieza.clave !== clave;
                pieza.boton.setAttribute("aria-current", String(pieza.clave === clave));
            });
        };
        piezas.forEach(({clave, boton, titulo}) => {
            boton.onclick = () => {
                ver(clave);
                arriba();
                if (this.abrirCapa) {
                    columnas.classList.add("viendo-grupo");
                    titulo.focus({preventScroll: true});
                    // Atrás vuelve al índice, sin repintar nada.
                    this.abrirCapa(() => {
                        columnas.classList.remove("viendo-grupo");
                        arriba();
                        boton.focus({preventScroll: true});
                    });
                }
            };
        });
        // Las cajas se marcan solas al cambiar algo (utilidades.crearAccionesGuardar).
        new MutationObserver(() => piezas.forEach(({zona, aviso}) => {
            aviso.hidden = !zona.querySelector("[data-cambios]");
        })).observe(contenido, {subtree: true, attributes: true, attributeFilter: ["data-cambios"]});
        // Al volver a Configuración se sigue en el último grupo.
        ver(this.grupo in grupos ? this.grupo : Object.keys(grupos)[0]);
        columnas.append(indice, contenido);
        return columnas;
    }

    // E-34: «repeating-linear-gradient» que intercala los colores en franjas iguales.
    // E-50: franjas rectas (90°) y más anchas, sin separación entre colores.
    franjasPanoleta(colores) {
        const lista = Array.isArray(colores) && colores.length ? colores : ["#d32f2f", "#bbdefb"];
        const ancho = 24;
        const tramos = lista.map((color, indice) =>
            color + " " + (indice * ancho) + "px " + ((indice + 1) * ancho) + "px");
        return "repeating-linear-gradient(90deg, " + tramos.join(", ") + ")";
    }

    // E-34: lista editable de colores (pañoleta). Devuelve el contenedor con valor() para
    // que el apartado lo envíe como un array.
    crearListaColores(colores) {
        const contenedor = document.createElement("div");
        contenedor.className = "lista-colores-panoleta";
        const filas = document.createElement("div");
        filas.className = "filas-colores-panoleta";
        // Muestra: una cabecera en miniatura (fondo del color principal) con la franja abajo,
        // tal como se verá arriba.
        const muestra = document.createElement("div");
        muestra.className = "muestra-panoleta";
        muestra.setAttribute("aria-hidden", "true");
        const franja = document.createElement("div");
        franja.className = "franja-muestra-panoleta";
        muestra.appendChild(franja);
        const anadir = document.createElement("button");
        anadir.type = "button";
        anadir.className = "boton boton-crear";
        anadir.textContent = idioma.texto("configuracion.anadir_color");
        const actualizar = () => {
            const valores = contenedor.valor();
            franja.style.background = this.franjasPanoleta(valores);
            filas.querySelectorAll(".boton-borrar").forEach((boton) => {
                boton.disabled = valores.length <= 1;
            });
            anadir.disabled = valores.length >= 8;
        };
        const crearFila = (color) => {
            const fila = document.createElement("div");
            fila.className = "fila-color-panoleta";
            const entrada = document.createElement("input");
            entrada.type = "color";
            entrada.value = color;
            entrada.setAttribute("aria-label", idioma.texto("configuracion.color_panoleta"));
            entrada.addEventListener("input", actualizar);
            const quitar = document.createElement("button");
            quitar.type = "button";
            quitar.className = "boton boton-borrar";
            quitar.textContent = idioma.texto("configuracion.quitar");
            quitar.onclick = () => {
                fila.remove();
                actualizar();
            };
            fila.append(entrada, quitar);
            filas.appendChild(fila);
        };
        contenedor.valor = () => Array.from(filas.querySelectorAll("input[type=color]"))
            .map((entrada) => entrada.value);
        anadir.onclick = () => {
            crearFila("#ffffff");
            actualizar();
        };
        (Array.isArray(colores) && colores.length ? colores : ["#d32f2f", "#bbdefb"]).forEach(crearFila);
        contenedor.append(muestra, filas, anadir);
        actualizar();
        return contenedor;
    }

    // E-52: «Mis preferencias», lo que cada usuario configura de su propia cuenta. Por ahora,
    // la contraseña; E-36 (parte 2) añadirá aquí el idioma.
    crearApartadoPreferencias(configuracion) {
        const caja = this.crearCaja(idioma.texto("configuracion.apartado_preferencias"));
        const subtitulo = document.createElement("h4");
        subtitulo.textContent = idioma.texto("configuracion.preferencias_contrasena");
        const explicacion = document.createElement("p");
        explicacion.textContent = idioma.texto("contrasena.explicacion");
        caja.append(subtitulo, explicacion);
        const cambio = new IngeriarCambioContrasena({
            utilidades: this.utilidades,
            prefijo: "preferencias-contrasena"
        });
        cambio.crearCampos(caja, Number(configuracion.contrasena_longitud_minima) || 8);
        caja.appendChild(this.utilidades.crearAccionesGuardar(caja, () => cambio.enviar().then(() => {
            alert(idioma.texto("contrasena.cambiada"));
        }), idioma.texto("contrasena.cambiar")));
        return caja;
    }

    // E-36 (parte 2): idioma de la propia cuenta. La primera opción es «el del grupo» (sin
    // elegir ninguno). Se guarda en el servidor, así vale en todos los dispositivos, y la página
    // se vuelve a cargar con los textos nuevos sin cerrar la sesión.
    crearApartadoIdioma(configuracion) {
        const caja = this.crearCaja(idioma.texto("configuracion.apartado_idioma"));
        const disponibles = configuracion.idiomas_disponibles || {};
        const grupo = configuracion.idioma || "es";
        const explicacion = document.createElement("p");
        explicacion.textContent = idioma.texto("configuracion.idioma_explicacion");
        const campo = document.createElement("div");
        campo.className = "campo";
        const etiqueta = document.createElement("label");
        etiqueta.htmlFor = "preferencias-idioma";
        etiqueta.textContent = idioma.texto("configuracion.campo_idioma_usuario");
        const selector = document.createElement("select");
        selector.id = "preferencias-idioma";
        const opciones = [["", idioma.texto("configuracion.idioma_del_grupo", {
            idioma: disponibles[grupo] || grupo
        })], ...Object.entries(disponibles)];
        opciones.forEach(([valor, nombre]) => {
            const opcion = document.createElement("option");
            opcion.value = valor;
            opcion.textContent = nombre;
            selector.appendChild(opcion);
        });
        const elegido = typeof usuarioActual !== "undefined" ? usuarioActual?.idioma : null;
        selector.value = elegido && elegido in disponibles ? elegido : "";
        campo.append(etiqueta, selector);
        caja.append(explicacion, campo);
        caja.appendChild(this.utilidades.crearAccionesGuardar(caja, () => {
            const nuevo = selector.value || null;
            return this.utilidades.enviarJson("api/cuenta.php?accion=guardar_idioma", {idioma: nuevo})
                .then(() => {
                    idioma.recordar(nuevo);
                    // Sin esto, el aviso de cambios sin guardar pararía la recarga.
                    delete caja.dataset.cambios;
                    IngeriarConfiguracion.abrirAlCargar();
                    window.location.reload();
                });
        }));
        return caja;
    }

    // E-82: tema de la propia cuenta. Se guarda y se ve al elegirlo.
    crearApartadoTema(configuracion) {
        const caja = this.crearCaja(idioma.texto("configuracion.apartado_tema"));
        const explicacion = document.createElement("p");
        explicacion.textContent = idioma.texto("configuracion.tema_explicacion");
        const campo = document.createElement("div");
        campo.className = "campo";
        const etiqueta = document.createElement("label");
        etiqueta.htmlFor = "preferencias-tema";
        etiqueta.textContent = idioma.texto("configuracion.campo_tema");
        const selector = document.createElement("select");
        selector.id = "preferencias-tema";
        [["", idioma.texto("configuracion.tema_del_grupo", {
            tema: idioma.texto("configuracion.tema_" + (configuracion.modo_oscuro ? "oscuro" : "claro"))
        })], ...["claro", "oscuro", "dispositivo"].map((valor) => [valor, idioma.texto("configuracion.tema_" + valor)])]
            .forEach(([valor, nombre]) => selector.add(new Option(nombre, valor)));
        selector.value = usuarioActual?.tema || "";
        selector.addEventListener("change", () => {
            const elegido = selector.value || null;
            selector.disabled = true;
            this.utilidades.enviarJson("api/cuenta.php?accion=guardar_tema", {tema: elegido})
                .then(() => {
                    usuarioActual.tema = elegido;
                    this.aplicarTema();
                })
                .catch((error) => {
                    selector.value = usuarioActual?.tema || "";
                    alert(error.message);
                })
                .finally(() => {
                    selector.disabled = false;
                    selector.focus();
                });
        });
        campo.append(etiqueta, selector);
        caja.append(explicacion, campo);
        return caja;
    }

    // Tras cambiar el idioma, la página se recarga y vuelve a Configuración (codigo.js).
    static abrirAlCargar() {
        try {
            sessionStorage.setItem("ingeriar-abrir", "configuracion");
        } catch {
            // Sin almacenamiento: se abre el inicio, como al entrar.
        }
    }

    static debeAbrirse() {
        try {
            const abrir = sessionStorage.getItem("ingeriar-abrir") === "configuracion";
            sessionStorage.removeItem("ingeriar-abrir");
            return abrir;
        } catch {
            return false;
        }
    }

    crearCaja(texto) {
        const caja = document.createElement("div");
        caja.className = "caja-configuracion vista-superficie";
        const titulo = document.createElement("h3");
        titulo.className = "titulo-configuracion";
        titulo.textContent = texto;
        caja.appendChild(titulo);
        return caja;
    }

    // Apartado de la configuración general: solo envía sus campos (el servidor conserva el resto).
    crearApartadoGeneral(nombre, campos, configuracion) {
        const caja = this.crearCaja(nombre);
        const controles = {};
        campos.forEach(([clave, texto, tipo]) => {
            const grupo = document.createElement("div");
            grupo.className = "campo";
            const etiqueta = document.createElement("label");
            etiqueta.textContent = texto;
            let entrada;
            if (tipo === "colores") {
                // E-34: no es un control de formulario: la etiqueta es un título del grupo.
                entrada = this.crearListaColores(configuracion[clave]);
                controles[clave] = entrada;
                const titulo = document.createElement("span");
                titulo.className = "etiqueta-campo";
                titulo.textContent = texto;
                grupo.classList.add("campo-colores-panoleta");
                grupo.append(titulo, entrada);
                caja.appendChild(grupo);
                return;
            }
            if (tipo === "select") {
                entrada = document.createElement("select");
                // E-36: el idioma del grupo, entre los ficheros que hay.
                const opciones = clave === "formato_nombre"
                    ? ["nombre_apellidos", "apellidos_nombre"]
                        .map((valor) => [valor, idioma.texto("configuracion." + valor)])
                    : clave === "idioma"
                        ? Object.entries(configuracion.idiomas_disponibles || {})
                        : clave === "reuniones_dia"
                            // El 1 de enero de 2024 fue lunes.
                            ? [1, 2, 3, 4, 5, 6, 7].map((dia) => [dia, this.utilidades.capitalizar(
                                idioma.fecha(new Date(2024, 0, dia), {weekday: "long"}))])
                            : [];
                opciones.forEach(([valor, textoOpcion]) => {
                    const opcion = document.createElement("option");
                    opcion.value = valor;
                    opcion.textContent = textoOpcion;
                    entrada.appendChild(opcion);
                });
            } else {
                entrada = document.createElement("input");
                entrada.type = tipo;
            }
            entrada.name = clave;
            const id = "config-" + clave;
            entrada.id = id;
            etiqueta.htmlFor = id;
            if (tipo === "checkbox") {
                entrada.checked = Boolean(configuracion[clave]);
            } else if (tipo === "file") {
                entrada.accept = "image/jpeg,image/png,image/webp";
            } else {
                entrada.value = configuracion[clave] ?? "";
            }
            if (tipo === "number") {
                entrada.min = "0";
            }
            controles[clave] = entrada;
            grupo.append(etiqueta, entrada);
            caja.appendChild(grupo);
        });
        caja.appendChild(this.utilidades.crearAccionesGuardar(caja, () => {
            const datos = {};
            let logo = null;
            Object.entries(controles).forEach(([clave, control]) => {
                if (typeof control.valor === "function") {
                    datos[clave] = control.valor();
                } else if (control.type === "file") {
                    logo = control.files[0] || null;
                } else if (control.type === "checkbox") {
                    datos[clave] = control.checked;
                } else {
                    datos[clave] = control.value;
                }
            });
            const formulario = new FormData();
            formulario.append("configuracion", JSON.stringify(datos));
            if (logo) {
                formulario.append("logo", logo);
            }
            return this.utilidades.enviarFormulario("api/superapi.php?ruta=configuracion", formulario)
                .then(() => this.cargar())
                .then(() => window.dispatchEvent(new CustomEvent("configuracion-actualizada")));
        }));
        return caja;
    }

    // Menú lateral, con la misma forma que en el menú (E-91): primero lo que no tiene comisión y
    // después un bloque por comisión, Reuniones y Aplicación. Las flechas de una entrada la mueven
    // dentro de su bloque y las del título mueven el bloque entero.
    // E-29 (parte 2): cada entrada lleva su comisión (desplegable); al cambiarla, pasa a ese bloque.
    // No la pueden cambiar las que ve el tutor (entradas_menu_tutor, del servidor, que también lo
    // exige) ni las de Reuniones y Aplicación, que tienen su bloque.
    crearApartadoMenu(ordenGuardado) {
        const caja = this.crearCaja(idioma.texto("configuracion.menu"));
        const ayuda = document.createElement("p");
        ayuda.textContent = idioma.texto("configuracion.menu_ayuda");
        const ayudaComisiones = document.createElement("p");
        ayudaComisiones.className = "ayuda-catalogo";
        ayudaComisiones.textContent = idioma.texto("configuracion.menu_comisiones_ayuda");
        const zona = document.createElement("div");
        zona.className = "editor-menu";
        const configuracion = this.configuracionActual || {};
        const comisiones = configuracion.comisiones_disponibles || [];
        const delTutor = new Set(configuracion.entradas_menu_tutor || []);
        const nombres = new Map(Array.from(document.querySelectorAll("#entidades > a[data-clave]"))
            .map((enlace) => [enlace.dataset.clave, enlace.textContent]));
        // Bloques que no son una comisión: su código empieza por «_».
        const bloqueFijo = new Map();
        (configuracion.grupos_menu || []).filter((grupo) => grupo.codigo.startsWith("_"))
            .forEach((grupo) => grupo.entradas.forEach((clave) => bloqueFijo.set(clave, grupo)));
        const nombreBloque = new Map([
            ...comisiones.filter((comision) => comision.activo).map((comision) => [comision.codigo, comision.nombre]),
            ...Array.from(bloqueFijo.values()).map((grupo) => [grupo.codigo, grupo.nombre])
        ]);
        const completar = (orden) => [...orden, ...Array.from(nombres.keys()).filter((clave) => !orden.includes(clave))];
        const predeterminado = IngeriarConfiguracion.ORDEN_MENU_PREDETERMINADO;
        const asignadas = new Map(Object.entries(configuracion.comisiones_menu || {}));
        // Los dos órdenes llevan también lo que ahora no se ve, para no perder su sitio al guardar.
        let entradas = completar(Array.isArray(ordenGuardado) && ordenGuardado.length ? ordenGuardado : predeterminado);
        let bloques = configuracion.orden_grupos_menu || Array.from(nombreBloque.keys());
        const bloquesPredeterminados = [
            ...comisiones.map((comision) => comision.codigo),
            ...bloques.filter((codigo) => codigo.startsWith("_")).sort().reverse()
        ];

        // Como en el menú, una entrada de una comisión desactivada sale sin bloque ("").
        const bloqueDe = (clave) => {
            const codigo = bloqueFijo.get(clave)?.codigo || asignadas.get(clave) || "";
            return nombreBloque.has(codigo) ? codigo : "";
        };
        const entradasDe = (bloque) => entradas.filter((clave) => nombres.has(clave) && bloqueDe(clave) === bloque);
        const intercambiar = (lista, a, b) => lista.map((valor) => (valor === a ? b : (valor === b ? a : valor)));
        const avisar = () => zona.dispatchEvent(new Event("change", {bubbles: true}));

        const crearFlecha = (sentido, nombre, vecino, mover) => {
            const boton = document.createElement("button");
            boton.type = "button";
            boton.className = "boton boton-mini boton-" + sentido;
            iconos.ponerEn(boton, sentido);
            boton.title = idioma.texto("configuracion." + sentido, {nombre});
            boton.setAttribute("aria-label", boton.title);
            boton.disabled = vecino === undefined;
            boton.onclick = () => {
                mover(vecino);
                avisar();
            };
            return boton;
        };
        // Las dos flechas de un elemento: lo cambian por su vecino de la lista visible.
        const crearFlechas = (clave, nombre, visibles, cambiar) => {
            const indice = visibles.indexOf(clave);
            return [["subir", visibles[indice - 1]], ["bajar", visibles[indice + 1]]].map(([sentido, vecino]) =>
                crearFlecha(sentido, nombre, vecino, (otro) => {
                    cambiar(otro);
                    pintar({clave, sentido});
                }));
        };
        const crearComision = (clave) => {
            const comision = document.createElement("select");
            comision.className = "comision-menu";
            comision.setAttribute("aria-label", idioma.texto("configuracion.comision_entrada", {nombre: nombres.get(clave)}));
            const fijo = bloqueFijo.get(clave);
            if (fijo) {
                comision.append(new Option(fijo.nombre, ""));
            } else {
                comision.append(new Option(idioma.texto("configuracion.sin_comision"), ""));
                comisiones.forEach((opcion) => comision.append(new Option(
                    opcion.activo ? opcion.nombre : idioma.texto("configuracion.comision_inactiva", {nombre: opcion.nombre}),
                    opcion.codigo
                )));
                comision.value = delTutor.has(clave) ? "" : (asignadas.get(clave) || "");
            }
            if (fijo || delTutor.has(clave)) {
                comision.disabled = true;
                comision.title = fijo
                    ? idioma.texto("configuracion.comision_menu_fija", {bloque: fijo.nombre})
                    : idioma.texto("configuracion.comision_menu_tutor");
            }
            comision.onchange = () => {
                comision.value ? asignadas.set(clave, comision.value) : asignadas.delete(clave);
                pintar({clave, sentido: "comision"});
                avisar();
            };
            return comision;
        };
        const pintar = (enfocar = null) => {
            const visibles = bloques.filter((codigo) => entradasDe(codigo).length);
            zona.replaceChildren(...["", ...visibles].map((codigo) => {
                const bloque = document.createElement("div");
                bloque.className = "bloque-orden-menu";
                if (codigo) {
                    const cabecera = document.createElement("div");
                    cabecera.className = "cabecera-bloque-menu";
                    cabecera.dataset.clave = "bloque:" + codigo;
                    const titulo = document.createElement("strong");
                    titulo.textContent = nombreBloque.get(codigo);
                    cabecera.append(titulo, ...crearFlechas(codigo,
                        idioma.texto("configuracion.bloque_menu", {nombre: nombreBloque.get(codigo)}), visibles,
                        (otro) => {
                            bloques = intercambiar(bloques, codigo, otro);
                        }));
                    bloque.appendChild(cabecera);
                }
                const lista = document.createElement("ol");
                lista.className = "lista-orden-menu";
                const suyas = entradasDe(codigo);
                suyas.forEach((clave) => {
                    const fila = document.createElement("li");
                    fila.className = "fila-orden-menu";
                    fila.dataset.clave = clave;
                    const nombre = document.createElement("span");
                    nombre.textContent = nombres.get(clave);
                    fila.append(nombre, crearComision(clave), ...crearFlechas(clave, nombres.get(clave), suyas, (otra) => {
                        entradas = intercambiar(entradas, clave, otra);
                    }));
                    lista.appendChild(fila);
                });
                bloque.appendChild(lista);
                return bloque;
            }));
            // El foco sigue en lo que se ha pulsado (o en la otra flecha, si esa ya no se puede
            // pulsar), para poder seguir con el teclado.
            if (enfocar) {
                const fila = zona.querySelector(`[data-clave="${enfocar.clave}"]`)
                    || zona.querySelector(`[data-clave="bloque:${enfocar.clave}"]`);
                const pulsada = fila?.querySelector(enfocar.sentido === "comision" ? "select" : ".boton-" + enfocar.sentido);
                (pulsada && !pulsada.disabled ? pulsada : fila?.querySelector("button:not(:disabled)"))?.focus();
            }
        };
        pintar();
        const restablecer = document.createElement("button");
        restablecer.type = "button";
        restablecer.className = "boton boton-cancelar";
        restablecer.textContent = idioma.texto("configuracion.orden_defecto");
        restablecer.onclick = () => {
            entradas = completar(predeterminado);
            bloques = [...bloquesPredeterminados];
            pintar();
            avisar();
        };
        caja.append(ayuda, ayudaComisiones, zona, restablecer);
        caja.appendChild(this.utilidades.crearAccionesGuardar(caja, () => {
            const datos = new FormData();
            datos.append("configuracion", JSON.stringify({
                orden_menu: entradas,
                // Si es el de las comisiones se guarda vacío, para que las siga si cambian.
                orden_grupos_menu: bloques.join() === bloquesPredeterminados.join() ? [] : bloques,
                comisiones_menu: Object.fromEntries(Array.from(asignadas).filter(([clave, codigo]) =>
                    codigo && !bloqueFijo.has(clave) && !delTutor.has(clave)))
            }));
            return this.utilidades.enviarFormulario("api/superapi.php?ruta=configuracion", datos)
                .then(() => this.cargar())
                .then(() => window.dispatchEvent(new CustomEvent("configuracion-actualizada")));
        }));
        return caja;
    }

    // Listas de la aplicación: tipos de evento, secciones y categorías se guardan juntas.
    crearApartadoListas(catalogos) {
        const caja = this.crearCaja(idioma.texto("configuracion.listas"));
        const tipos = this.crearEditorCatalogo(idioma.texto("configuracion.tipos_evento"),
            catalogos.tipos_evento || [], "tipos");
        const secciones = this.crearEditorCatalogo(idioma.texto("configuracion.secciones"),
            catalogos.secciones || [], "secciones");
        const categorias = this.crearEditorCatalogo(idioma.texto("configuracion.categorias_factura"),
            catalogos.categorias_factura || [], "categorias");
        caja.append(tipos, secciones, categorias);
        caja.appendChild(this.utilidades.crearAccionesGuardar(caja, () =>
            this.utilidades.enviarJson("api/superapi.php?ruta=catalogos", {
                tipos_evento: this.leerEditorCatalogo(tipos),
                secciones: this.leerEditorCatalogo(secciones),
                categorias_factura: this.leerEditorCatalogo(categorias)
            }).then(() => this.cargar())
                .then(() => window.dispatchEvent(new CustomEvent("configuracion-actualizada")))
        ));
        return caja;
    }

    // E-75: los apartados que salen en todas las reuniones. Cada cambio se guarda solo.
    crearBloqueApartadosReunion() {
        const caja = this.crearCaja(idioma.texto("reuniones.apartados_base"));
        const contenido = document.createElement("div");
        contenido.textContent = idioma.texto("comun.cargando");
        caja.appendChild(contenido);
        // Con las reuniones apagadas no sale. Se mira otra vez al guardar, por si se han encendido.
        this.actualizarApartadosReunion = () => {
            const activas = Boolean(this.configuracionActual.reuniones_activas);
            if (activas && caja.hidden) {
                this.apartadosReunion.pintarBase(contenido);
            }
            caja.hidden = !activas;
        };
        caja.hidden = true;
        this.actualizarApartadosReunion();
        return caja;
    }

    // Acceso al instalador (E-18). Con datos ya instalados, el instalador exige la sesión de
    // un administrador y no borra nada: sirve para revisar o crear tablas que falten.
    crearBloqueInstalacion() {
        const caja = this.crearCaja(idioma.texto("configuracion.instalacion"));
        const ayuda = document.createElement("p");
        ayuda.textContent = idioma.texto("configuracion.instalacion_ayuda");
        const enlace = document.createElement("a");
        enlace.className = "boton boton-editar";
        enlace.href = "instalador.html";
        enlace.target = "_blank";
        enlace.rel = "noopener";
        enlace.textContent = idioma.texto("configuracion.abrir_instalador");
        caja.append(ayuda, enlace);
        return caja;
    }

    // Cargos y permisos (E-13). Un solo botón Guardar para todo (E-18). El administrador no se
    // puede modificar. E-29: tres partes: las comisiones, los cargos adicionales (cada uno con
    // su comisión) y la tabla de permisos.
    crearBloqueRoles() {
        const bloque = document.createElement("div");
        bloque.className = "caja-configuracion vista-superficie";
        const titulo = document.createElement("h3");
        titulo.className = "titulo-configuracion";
        titulo.textContent = idioma.texto("configuracion.roles");
        const ayuda = document.createElement("p");
        ayuda.textContent = idioma.texto("configuracion.roles_ayuda");
        const contenido = document.createElement("div");
        contenido.className = "partes-roles";
        contenido.textContent = idioma.texto("comun.cargando");
        bloque.append(titulo, ayuda, contenido);

        let partes = null;
        const cargar = () => this.utilidades.obtenerJson("api/superapi.php?ruta=roles")
            .then((datos) => {
                const comisiones = this.crearListaComisiones(datos.comisiones || [], cargar);
                const cargos = this.crearListaCargos(
                    datos.roles.filter((rol) => !rol.basico), datos.comisiones || [], cargar
                );
                const tabla = this.crearTablaRoles(datos);
                partes = {datos, comisiones, cargos, tabla};
                contenido.replaceChildren(comisiones.caja, cargos.caja, tabla.caja);
            })
            .catch((error) => {
                contenido.textContent = error.message;
            });
        cargar();
        // Primero las comisiones y después los cargos: el servidor comprueba en cada paso que
        // alguien siga pudiendo gestionar los cargos.
        bloque.append(this.utilidades.crearAccionesGuardar(bloque, () => {
            if (!partes) {
                return Promise.resolve();
            }
            const envios = [
                ...partes.comisiones.leer().map((comision) => ["comisiones", {
                    ...comision,
                    permisos: partes.tabla.permisos("comision:" + comision.codigo)
                }]),
                ...partes.datos.roles
                    .filter((rol) => rol.basico && rol.codigo !== "administrador")
                    .map((rol) => ["roles", {
                        codigo: rol.codigo,
                        nombre: partes.tabla.nombreBasico(rol.codigo),
                        activo: true,
                        orden: rol.orden,
                        permisos: partes.tabla.permisos("rol:" + rol.codigo)
                    }]),
                ...partes.cargos.leer().map((cargo) => ["roles", {
                    ...cargo,
                    permisos: partes.tabla.permisos("rol:" + cargo.codigo)
                }])
            ];
            return envios.reduce((cadena, [ruta, datos]) => cadena.then(() => this.utilidades.enviarJson(
                "api/superapi.php?ruta=" + ruta, datos
            )), Promise.resolve()).then(cargar);
        }));
        return bloque;
    }

    // E-29: comisiones, una fila por comisión (nombre, activa y flechas para ordenarlas), con la
    // misma rejilla en todas. No se borran: se desactivan. Debajo, el alta de una comisión.
    crearListaComisiones(comisiones, recargar) {
        const caja = document.createElement("section");
        caja.className = "parte-roles";
        const titulo = document.createElement("h4");
        titulo.textContent = idioma.texto("configuracion.comisiones");
        const ayuda = document.createElement("p");
        ayuda.className = "ayuda-catalogo";
        ayuda.textContent = idioma.texto("configuracion.comisiones_ayuda");
        const lista = document.createElement("ol");
        lista.className = "lista-comisiones";
        const ajustarFlechas = () => {
            const filas = Array.from(lista.children);
            filas.forEach((fila, indice) => {
                fila.querySelector(".boton-subir").disabled = indice === 0;
                fila.querySelector(".boton-bajar").disabled = indice === filas.length - 1;
            });
        };
        comisiones.forEach((comision) => {
            const fila = document.createElement("li");
            fila.className = "fila-comision";
            fila.dataset.codigo = comision.codigo;
            const codigo = document.createElement("code");
            codigo.textContent = comision.codigo;
            const nombre = document.createElement("input");
            nombre.type = "text";
            nombre.value = comision.nombre;
            nombre.required = true;
            nombre.maxLength = 100;
            nombre.dataset.campo = "nombre";
            nombre.setAttribute("aria-label", idioma.texto("configuracion.nombre_comision", {codigo: comision.codigo}));
            const activo = document.createElement("label");
            const casilla = document.createElement("input");
            casilla.type = "checkbox";
            casilla.checked = comision.activo;
            casilla.dataset.campo = "activo";
            activo.append(casilla, " " + idioma.texto("configuracion.activa"));
            const mover = (desplazamiento) => {
                const destino = desplazamiento < 0 ? fila.previousElementSibling : fila.nextElementSibling;
                if (!destino) {
                    return;
                }
                lista.insertBefore(fila, desplazamiento < 0 ? destino : destino.nextElementSibling);
                ajustarFlechas();
                // El foco se queda en la flecha pulsada, si sigue activa; si no, en la otra.
                const boton = fila.querySelector(desplazamiento < 0 ? ".boton-subir" : ".boton-bajar");
                (boton.disabled ? fila.querySelector(desplazamiento < 0 ? ".boton-bajar" : ".boton-subir") : boton).focus();
                lista.dispatchEvent(new Event("change", {bubbles: true}));
            };
            const flecha = (icono, clase, clave, desplazamiento) => {
                const boton = document.createElement("button");
                boton.type = "button";
                boton.className = "boton boton-mini " + clase;
                iconos.ponerEn(boton, icono);
                boton.title = idioma.texto(clave, {nombre: comision.nombre});
                boton.setAttribute("aria-label", boton.title);
                boton.onclick = () => mover(desplazamiento);
                return boton;
            };
            fila.append(codigo, nombre, activo,
                flecha("subir", "boton-subir", "configuracion.subir", -1),
                flecha("bajar", "boton-bajar", "configuracion.bajar", 1));
            fila.comision = comision;
            lista.appendChild(fila);
        });
        ajustarFlechas();
        caja.append(titulo, ayuda, lista, this.crearFormularioAlta({
            ruta: "comisiones",
            claveCodigo: "configuracion.codigo_comision",
            clavePlaceholder: "configuracion.codigo_comision_placeholder",
            claveNombre: "configuracion.nombre_comision_nueva",
            clavePlaceholderNombre: "configuracion.nombre_comision_placeholder",
            claveBoton: "configuracion.nueva_comision",
            orden: (comisiones.length + 1) * 10
        }, recargar));
        return {
            caja,
            leer: () => Array.from(lista.children).map((fila, indice) => ({
                codigo: fila.dataset.codigo,
                nombre: fila.querySelector("[data-campo='nombre']").value.trim(),
                activo: fila.querySelector("[data-campo='activo']").checked,
                orden: (indice + 1) * 10
            }))
        };
    }

    // E-29: cargos adicionales, una fila por cargo: nombre, comisión y activo. Debajo, el alta
    // de un cargo adicional (los básicos son fijos).
    crearListaCargos(cargos, comisiones, recargar) {
        const caja = document.createElement("section");
        caja.className = "parte-roles";
        const titulo = document.createElement("h4");
        titulo.textContent = idioma.texto("configuracion.cargos_adicionales");
        const ayuda = document.createElement("p");
        ayuda.className = "ayuda-catalogo";
        ayuda.textContent = idioma.texto("configuracion.cargos_adicionales_ayuda");
        const lista = document.createElement("ul");
        lista.className = "lista-cargos-adicionales";
        cargos.forEach((cargo) => {
            const fila = document.createElement("li");
            fila.className = "fila-cargo-adicional";
            fila.dataset.codigo = cargo.codigo;
            const codigo = document.createElement("code");
            codigo.textContent = cargo.codigo;
            const nombre = document.createElement("input");
            nombre.type = "text";
            nombre.value = cargo.nombre;
            nombre.required = true;
            nombre.maxLength = 100;
            nombre.dataset.campo = "nombre";
            nombre.setAttribute("aria-label", idioma.texto("configuracion.nombre_cargo", {codigo: cargo.codigo}));
            const comision = document.createElement("select");
            comision.dataset.campo = "comision";
            comision.setAttribute("aria-label", idioma.texto("configuracion.comision_de", {cargo: cargo.nombre}));
            comision.append(new Option(idioma.texto("configuracion.sin_comision"), ""));
            comisiones.forEach((opcion) => comision.append(new Option(
                opcion.activo ? opcion.nombre : idioma.texto("configuracion.comision_inactiva", {nombre: opcion.nombre}),
                opcion.codigo
            )));
            comision.value = cargo.comision || "";
            const activo = document.createElement("label");
            const casilla = document.createElement("input");
            casilla.type = "checkbox";
            casilla.checked = cargo.activo;
            casilla.dataset.campo = "activo";
            activo.append(casilla, " " + idioma.texto("configuracion.activo"));
            fila.append(codigo, nombre, comision, activo);
            fila.cargo = cargo;
            lista.appendChild(fila);
        });
        caja.append(titulo, ayuda, lista, this.crearFormularioAlta({
            ruta: "roles",
            claveCodigo: "configuracion.codigo_cargo",
            clavePlaceholder: "configuracion.codigo_cargo_placeholder",
            claveNombre: "configuracion.nombre_cargo_nuevo",
            clavePlaceholderNombre: "configuracion.nombre_cargo_placeholder",
            claveBoton: "configuracion.nuevo_cargo",
            orden: 100
        }, recargar));
        return {
            caja,
            leer: () => Array.from(lista.children).map((fila) => ({
                codigo: fila.dataset.codigo,
                nombre: fila.querySelector("[data-campo='nombre']").value.trim(),
                activo: fila.querySelector("[data-campo='activo']").checked,
                orden: fila.cargo.orden,
                comision: fila.querySelector("[data-campo='comision']").value || null
            }))
        };
    }

    // Tabla de permisos (E-13): una fila por permiso. E-29: con veinte cargos no cabe una columna
    // por cargo. Hay columna para cada cargo básico, cada comisión y cada cargo adicional sin
    // comisión o con permisos propios. Los demás se añaden con «Mostrar la columna de un cargo»,
    // así ningún permiso queda oculto y se le pueden dar permisos propios a un cargo de comisión.
    crearTablaRoles(datos) {
        const caja = document.createElement("section");
        caja.className = "parte-roles";
        const titulo = document.createElement("h4");
        titulo.textContent = idioma.texto("configuracion.tabla_permisos");
        const ayuda = document.createElement("p");
        ayuda.className = "ayuda-catalogo";
        ayuda.textContent = idioma.texto("configuracion.tabla_permisos_ayuda");
        const contenedor = document.createElement("div");
        contenedor.className = "contenedor-tabla-roles";
        const selector = document.createElement("div");
        selector.className = "mostrar-columna-cargo";
        // Mostrar una columna no es un cambio que haya que guardar.
        selector.dataset.sinCambios = "1";
        caja.append(titulo, ayuda, contenedor, selector);

        const comisiones = datos.comisiones || [];
        // Permisos marcados de cada columna («rol:código» o «comision:código»). Se guardan aquí
        // para no perderlos al volver a pintar la tabla cuando se muestra otra columna.
        const marcas = new Map();
        datos.roles.forEach((rol) => marcas.set("rol:" + rol.codigo, new Set(rol.permisos)));
        comisiones.forEach((comision) => marcas.set("comision:" + comision.codigo, new Set(comision.permisos)));
        const nombresBasicos = new Map();
        datos.roles.filter((rol) => rol.basico).forEach((rol) => {
            const nombre = document.createElement("input");
            nombre.type = "text";
            nombre.value = rol.nombre;
            nombre.maxLength = 100;
            nombre.disabled = rol.codigo === "administrador";
            nombre.setAttribute("aria-label", idioma.texto("configuracion.nombre_cargo", {codigo: rol.codigo}));
            nombresBasicos.set(rol.codigo, nombre);
        });
        const visibles = new Set(datos.roles
            .filter((rol) => !rol.basico && (!rol.comision || rol.permisos.length > 0))
            .map((rol) => rol.codigo));
        const nombreComision = (codigo) => comisiones.find((comision) => comision.codigo === codigo)?.nombre || codigo;

        const pintar = (enfocar = null) => {
            const columnas = [
                ...datos.roles.filter((rol) => rol.basico).map((rol) => ({
                    clave: "rol:" + rol.codigo,
                    nombre: rol.nombre,
                    control: nombresBasicos.get(rol.codigo),
                    tipo: idioma.texto("configuracion.basico"),
                    fija: rol.codigo === "administrador"
                })),
                ...comisiones.map((comision) => ({
                    clave: "comision:" + comision.codigo,
                    nombre: comision.nombre,
                    tipo: idioma.texto(comision.activo ? "configuracion.comision" : "configuracion.comision_desactivada")
                })),
                ...datos.roles.filter((rol) => !rol.basico && visibles.has(rol.codigo)).map((rol) => ({
                    clave: "rol:" + rol.codigo,
                    nombre: rol.nombre,
                    tipo: rol.comision
                        ? idioma.texto("configuracion.cargo_de", {comision: nombreComision(rol.comision)})
                        : idioma.texto("configuracion.adicional")
                }))
            ];
            const tabla = document.createElement("table");
            tabla.className = "tabla-roles";
            const cabecera = document.createElement("tr");
            const vacia = document.createElement("th");
            vacia.textContent = idioma.texto("configuracion.permiso");
            vacia.scope = "col";
            cabecera.appendChild(vacia);
            columnas.forEach((columna) => {
                const celda = document.createElement("th");
                celda.scope = "col";
                if (columna.control) {
                    celda.appendChild(columna.control);
                } else {
                    const nombre = document.createElement("span");
                    nombre.className = "nombre-columna-cargo";
                    nombre.textContent = columna.nombre;
                    celda.appendChild(nombre);
                }
                const tipo = document.createElement("small");
                tipo.textContent = columna.tipo;
                celda.appendChild(tipo);
                cabecera.appendChild(celda);
            });
            tabla.appendChild(cabecera);
            datos.permisos.forEach((permiso) => {
                const fila = document.createElement("tr");
                const descripcion = document.createElement("th");
                descripcion.scope = "row";
                descripcion.textContent = permiso.descripcion;
                const codigo = document.createElement("small");
                codigo.textContent = permiso.codigo;
                descripcion.append(document.createElement("br"), codigo);
                fila.appendChild(descripcion);
                columnas.forEach((columna) => {
                    const celda = document.createElement("td");
                    const casilla = document.createElement("input");
                    casilla.type = "checkbox";
                    casilla.value = permiso.codigo;
                    casilla.checked = marcas.get(columna.clave).has(permiso.codigo);
                    casilla.disabled = Boolean(columna.fija);
                    casilla.setAttribute("aria-label", idioma.texto("configuracion.permiso_para", {
                        permiso: permiso.descripcion,
                        cargo: columna.nombre
                    }));
                    casilla.onchange = () => {
                        const conjunto = marcas.get(columna.clave);
                        casilla.checked ? conjunto.add(permiso.codigo) : conjunto.delete(permiso.codigo);
                    };
                    // E-27: la etiqueta ocupa la celda, así se pulsa en toda ella y no solo en la
                    // casilla (en el móvil, 40 × 40). El nombre accesible sigue en aria-label.
                    const zona = document.createElement("label");
                    zona.className = "zona-casilla";
                    zona.appendChild(casilla);
                    celda.appendChild(zona);
                    fila.appendChild(celda);
                });
                tabla.appendChild(fila);
            });
            contenedor.replaceChildren(tabla);

            // Cargos de comisión sin columna: se pueden mostrar para darles permisos propios.
            const ocultos = datos.roles.filter((rol) => !rol.basico && !visibles.has(rol.codigo));
            selector.replaceChildren();
            if (ocultos.length > 0) {
                const lista = document.createElement("select");
                lista.setAttribute("aria-label", idioma.texto("configuracion.mostrar_columna"));
                ocultos.forEach((rol) => lista.append(new Option(
                    idioma.texto("configuracion.cargo_y_comision", {cargo: rol.nombre, comision: nombreComision(rol.comision)}),
                    rol.codigo
                )));
                const mostrar = document.createElement("button");
                mostrar.type = "button";
                mostrar.className = "boton boton-cancelar";
                mostrar.textContent = idioma.texto("configuracion.mostrar_columna");
                mostrar.onclick = () => {
                    visibles.add(lista.value);
                    pintar(lista.value);
                };
                selector.append(lista, mostrar);
            }
            // Tras mostrar una columna, el foco va a su primera casilla.
            if (enfocar) {
                const indice = columnas.findIndex((columna) => columna.clave === "rol:" + enfocar);
                tabla.rows[1]?.cells[indice + 1]?.querySelector("input")?.focus();
            }
        };
        pintar();
        return {
            caja,
            permisos: (clave) => Array.from(marcas.get(clave) || []),
            nombreBasico: (codigo) => nombresBasicos.get(codigo).value.trim()
        };
    }

    // Alta inmediata de un cargo adicional o de una comisión (código y nombre). Crear es una
    // acción propia: no cuenta como cambio sin guardar.
    crearFormularioAlta(opciones, recargar) {
        const formulario = document.createElement("form");
        formulario.className = "formulario-cargo";
        formulario.dataset.sinCambios = "1";
        const codigo = document.createElement("input");
        codigo.placeholder = idioma.texto(opciones.clavePlaceholder);
        codigo.pattern = "[a-z][a-z0-9_]{1,49}";
        codigo.required = true;
        codigo.setAttribute("aria-label", idioma.texto(opciones.claveCodigo));
        const nombre = document.createElement("input");
        nombre.placeholder = idioma.texto(opciones.clavePlaceholderNombre);
        nombre.required = true;
        nombre.maxLength = 100;
        nombre.setAttribute("aria-label", idioma.texto(opciones.claveNombre));
        const crear = document.createElement("button");
        crear.type = "submit";
        crear.className = "boton";
        crear.textContent = idioma.texto(opciones.claveBoton);
        formulario.append(codigo, nombre, crear);
        formulario.onsubmit = (envio) => {
            envio.preventDefault();
            this.utilidades.enviarJson("api/superapi.php?ruta=" + opciones.ruta, {
                codigo: codigo.value.trim(),
                nombre: nombre.value.trim(),
                activo: true,
                orden: opciones.orden,
                permisos: []
            }).then(recargar).catch((error) => alert(error.message));
        };
        return formulario;
    }

    // Datos vencidos (E-06): educandos de baja cuyo plazo de conservación ha pasado.
    // El servidor decide qué está vencido y solo borra eso.
    crearBloqueVencidos() {
        const bloque = document.createElement("div");
        bloque.className = "caja-configuracion vista-superficie";
        const titulo = document.createElement("h3");
        titulo.className = "titulo-configuracion";
        titulo.textContent = idioma.texto("configuracion.vencidos");
        const contenido = document.createElement("div");
        contenido.textContent = idioma.texto("comun.cargando");
        bloque.append(titulo, contenido);

        const crearCasilla = (nombre, valor, texto) => {
            const etiqueta = document.createElement("label");
            etiqueta.className = "casilla-vencido";
            const casilla = document.createElement("input");
            casilla.type = "checkbox";
            casilla.name = nombre;
            casilla.value = valor;
            casilla.checked = true;
            etiqueta.append(casilla, " " + texto);
            return etiqueta;
        };

        const cargar = () => this.utilidades.obtenerJson(
            "api/superapi.php?ruta=conservacion"
        ).then((datos) => {
            contenido.replaceChildren();
            const ayuda = document.createElement("p");
            ayuda.textContent = idioma.texto("configuracion.vencidos_ayuda", {
                n: datos.plazo_anos,
                fecha: idioma.fecha(datos.fecha_limite)
            });
            contenido.appendChild(ayuda);
            if (datos.educandos.length === 0) {
                const vacio = document.createElement("p");
                vacio.className = "sin-datos";
                vacio.textContent = idioma.texto("configuracion.sin_vencidos");
                contenido.appendChild(vacio);
                return;
            }
            const lista = document.createElement("div");
            lista.className = "lista-vencidos";
            datos.educandos.forEach((educando) => {
                lista.appendChild(crearCasilla(
                    "educandos",
                    educando.id,
                    idioma.texto("configuracion.educando_vencido", {
                        nombre: educando.nombre,
                        apellidos: educando.apellidos,
                        fecha: idioma.fecha(educando.fecha_baja),
                        archivos: idioma.texto("configuracion.n_archivos", {n: educando.archivos})
                    })
                ));
            });
            contenido.appendChild(lista);
            if (datos.tutores_sin_educandos.length > 0) {
                const textoTutores = document.createElement("p");
                textoTutores.textContent = idioma.texto("configuracion.tutores_sin_educandos");
                const listaTutores = document.createElement("div");
                listaTutores.className = "lista-vencidos";
                datos.tutores_sin_educandos.forEach((tutor) => {
                    const casilla = crearCasilla(
                        "tutores",
                        tutor.id,
                        idioma.texto("configuracion.tutor_vencido", {
                            nombre: tutor.nombre,
                            apellidos: tutor.apellidos,
                            email: tutor.email
                        })
                    );
                    casilla.querySelector("input").checked = false;
                    listaTutores.appendChild(casilla);
                });
                contenido.append(textoTutores, listaTutores);
            }
            const borrar = document.createElement("button");
            borrar.type = "button";
            borrar.className = "boton boton-borrar";
            borrar.textContent = idioma.texto("configuracion.eliminar_definitivamente");
            borrar.onclick = () => {
                const marcados = (nombre) => Array.from(
                    contenido.querySelectorAll('input[name="' + nombre + '"]:checked')
                ).map((casilla) => Number(casilla.value));
                const seleccion = {
                    educandos: marcados("educandos"),
                    tutores: marcados("tutores")
                };
                if (seleccion.educandos.length + seleccion.tutores.length === 0) {
                    alert(idioma.texto("configuracion.nada_seleccionado"));
                    return;
                }
                if (!confirm(idioma.texto("configuracion.confirmar_vencidos", {
                    educandos: idioma.texto("configuracion.n_educandos", {n: seleccion.educandos.length}),
                    tutores: idioma.texto("configuracion.n_tutores", {n: seleccion.tutores.length})
                }))) {
                    return;
                }
                this.utilidades.enviarJson(
                    "api/superapi.php?ruta=conservacion",
                    seleccion
                ).then((resultado) => {
                    alert(idioma.texto("configuracion.borrados_vencidos", {
                        educandos: idioma.texto("configuracion.n_educandos", {n: resultado.educandos}),
                        tutores: idioma.texto("configuracion.n_tutores", {n: resultado.tutores}),
                        archivos: idioma.texto("configuracion.n_archivos", {n: resultado.archivos})
                    }));
                    return cargar();
                }).catch((error) => alert(error.message));
            };
            contenido.appendChild(borrar);
        }).catch((error) => {
            contenido.textContent = error.message;
        });

        cargar();
        return bloque;
    }

    // Rondas vencidas (E-16): se borran la carpeta de la ronda (circulares de todos los
    // educandos) y las respuestas de asistencia de sus eventos. Las fichas permanentes no.
    crearBloqueRondasVencidas() {
        const bloque = document.createElement("div");
        bloque.className = "caja-configuracion vista-superficie";
        const titulo = document.createElement("h3");
        titulo.className = "titulo-configuracion";
        titulo.textContent = idioma.texto("configuracion.rondas_vencidas");
        const contenido = document.createElement("div");
        contenido.textContent = idioma.texto("comun.cargando");
        bloque.append(titulo, contenido);

        const cargar = () => this.utilidades.obtenerJson(
            "api/superapi.php?ruta=conservacion_rondas"
        ).then((datos) => {
            contenido.replaceChildren();
            const ayuda = document.createElement("p");
            ayuda.textContent = idioma.texto("configuracion.rondas_ayuda", {n: datos.plazo_anos});
            contenido.appendChild(ayuda);
            if (datos.rondas.length === 0) {
                const vacio = document.createElement("p");
                vacio.className = "sin-datos";
                vacio.textContent = idioma.texto("configuracion.sin_rondas");
                contenido.appendChild(vacio);
                return;
            }
            const lista = document.createElement("div");
            lista.className = "lista-vencidos";
            datos.rondas.forEach((ronda) => {
                const etiqueta = document.createElement("label");
                etiqueta.className = "casilla-vencido";
                const casilla = document.createElement("input");
                casilla.type = "checkbox";
                casilla.name = "rondas";
                casilla.value = ronda.ronda;
                casilla.checked = true;
                etiqueta.append(casilla, " " + idioma.texto("configuracion.ronda_vencida", {
                    ronda: ronda.ronda,
                    desde: idioma.fecha(ronda.desde),
                    hasta: idioma.fecha(ronda.hasta),
                    archivos: idioma.texto("configuracion.n_archivos", {n: ronda.archivos}),
                    asistencias: idioma.texto("configuracion.n_respuestas", {n: ronda.asistencias}),
                    facturas: idioma.texto("configuracion.n_facturas", {n: ronda.facturas}),
                    reuniones: idioma.texto("configuracion.n_reuniones", {n: ronda.reuniones})
                }));
                lista.appendChild(etiqueta);
                // E-68: las reuniones sin acta archivada no se borran.
                if (ronda.reuniones_sin_acta > 0) {
                    const aviso = document.createElement("div");
                    aviso.className = "fichas-sin-educando";
                    aviso.textContent = idioma.texto("configuracion.reuniones_sin_acta", {n: ronda.reuniones_sin_acta});
                    lista.appendChild(aviso);
                }
                // E-38: fichas de educandos que ya no existen; se borran con esta ronda.
                if (ronda.sin_educando.length > 0) {
                    const fichas = document.createElement("div");
                    fichas.className = "fichas-sin-educando";
                    const texto = document.createElement("span");
                    texto.textContent = idioma.texto("configuracion.fichas_sin_educando");
                    const carpetas = document.createElement("ul");
                    ronda.sin_educando.forEach((ficha) => {
                        const elemento = document.createElement("li");
                        elemento.textContent = idioma.texto("configuracion.ficha_sin_educando", {
                            carpeta: ficha.carpeta,
                            archivos: idioma.texto("configuracion.n_archivos", {n: ficha.archivos})
                        });
                        carpetas.appendChild(elemento);
                    });
                    fichas.append(texto, carpetas);
                    lista.appendChild(fichas);
                }
            });
            const borrar = document.createElement("button");
            borrar.type = "button";
            borrar.className = "boton boton-borrar";
            borrar.textContent = idioma.texto("configuracion.eliminar_rondas");
            borrar.onclick = () => {
                const rondas = Array.from(
                    contenido.querySelectorAll('input[name="rondas"]:checked')
                ).map((casilla) => casilla.value);
                if (rondas.length === 0) {
                    alert(idioma.texto("configuracion.ninguna_ronda"));
                    return;
                }
                if (!confirm(idioma.texto("configuracion.confirmar_rondas", {rondas: rondas.join(", ")}))) {
                    return;
                }
                this.utilidades.enviarJson(
                    "api/superapi.php?ruta=conservacion_rondas",
                    {rondas}
                ).then((resultado) => {
                    alert(idioma.texto("configuracion.borradas_rondas", {
                        rondas: resultado.rondas.join(", "),
                        archivos: idioma.texto("configuracion.n_archivos", {n: resultado.archivos}),
                        asistencias: idioma.texto("configuracion.n_respuestas", {n: resultado.asistencias}),
                        facturas: idioma.texto("configuracion.n_facturas", {n: resultado.facturas}),
                        reuniones: idioma.texto("configuracion.n_reuniones", {n: resultado.reuniones})
                    }));
                    return cargar();
                }).catch((error) => alert(error.message));
            };
            contenido.append(lista, borrar);
        }).catch((error) => {
            contenido.textContent = error.message;
        });

        cargar();
        return bloque;
    }

    // Política de privacidad (E-37): versiones publicadas, quién falta por aceptarla y
    // publicación de una nueva, siempre después de ver el borrador completo.
    crearBloquePolitica() {
        const bloque = this.crearCaja(idioma.texto("configuracion.politica"));
        const ayuda = document.createElement("p");
        ayuda.textContent = idioma.texto("configuracion.politica_ayuda");
        const contenido = document.createElement("div");
        contenido.textContent = idioma.texto("comun.cargando");
        // Aquí se abre el borrador o una versión publicada.
        const visor = document.createElement("div");
        visor.className = "visor-politica";
        visor.hidden = true;
        bloque.append(ayuda, contenido, visor);

        const crearTexto = (texto, clase = "") => {
            const parrafo = document.createElement("p");
            parrafo.className = clase;
            parrafo.textContent = texto;
            return parrafo;
        };
        const crearBoton = (texto, clase, alPulsar) => {
            const boton = document.createElement("button");
            boton.type = "button";
            boton.className = "boton " + clase;
            boton.textContent = texto;
            boton.onclick = () => {
                boton.disabled = true;
                alPulsar()
                    .catch((error) => alert(error.message))
                    .finally(() => {
                        boton.disabled = false;
                    });
            };
            return boton;
        };
        const abrirVisor = (politica) => {
            const texto = document.createElement("div");
            texto.className = "texto-politica";
            texto.tabIndex = 0;
            texto.setAttribute("role", "region");
            texto.setAttribute("aria-label", idioma.texto("configuracion.politica"));
            this.utilidades.pintarPolitica(texto, politica);
            visor.replaceChildren(texto);
            visor.hidden = false;
            texto.focus();
        };

        const revisar = (esPrimera) => this.utilidades.obtenerJson(
            "api/privacidad.php?accion=vista_previa"
        ).then((borrador) => {
            abrirVisor(borrador.contenido);
            const pie = document.createElement("div");
            pie.className = "acciones-caja";
            const casilla = document.createElement("input");
            casilla.type = "checkbox";
            casilla.checked = true;
            // La primera versión se pide siempre: la casilla solo sale en las siguientes.
            if (!esPrimera) {
                const etiqueta = document.createElement("label");
                etiqueta.append(casilla, " " + idioma.texto("configuracion.politica_volver_a_pedir"));
                pie.appendChild(etiqueta);
            }
            pie.append(
                crearBoton(idioma.texto("comun.cancelar"), "boton-cancelar", () => {
                    visor.hidden = true;
                    return Promise.resolve();
                }),
                crearBoton(idioma.texto("configuracion.politica_publicar"), "boton-crear", () => {
                    if (!confirm(idioma.texto("configuracion.politica_confirmar"))) {
                        return Promise.resolve();
                    }
                    return this.utilidades.enviarJson("api/privacidad.php?accion=publicar", {
                        huella: borrador.huella,
                        requiere_aceptacion: casilla.checked
                    }).then(() => {
                        visor.hidden = true;
                        // Si exige aceptación, esta misma petición lleva a aceptarla.
                        return cargar();
                    });
                })
            );
            visor.appendChild(pie);
        });

        const cargar = () => this.utilidades.obtenerJson(
            "api/privacidad.php?accion=estado"
        ).then((datos) => {
            contenido.replaceChildren();
            if (datos.versiones.length === 0) {
                contenido.appendChild(crearTexto(idioma.texto("configuracion.politica_sin_publicar"), "aviso-copias"));
            } else {
                if (datos.borrador_distinto) {
                    contenido.appendChild(crearTexto(idioma.texto("configuracion.politica_distinta"), "aviso-copias"));
                }
                const lista = document.createElement("ul");
                lista.className = "lista-politicas";
                datos.versiones.forEach((version) => {
                    const fila = document.createElement("li");
                    [
                        idioma.texto("configuracion.politica_version", {
                            version: version.version,
                            fecha: idioma.fechaHora(version.fecha, {dateStyle: "short", timeStyle: "short"})
                        }),
                        idioma.texto(version.requiere_aceptacion
                            ? "configuracion.politica_exige" : "configuracion.politica_no_exige"),
                        idioma.texto("configuracion.politica_aceptaciones", {n: version.aceptaciones})
                    ].forEach((texto) => {
                        const celda = document.createElement("span");
                        celda.textContent = texto;
                        fila.appendChild(celda);
                    });
                    fila.appendChild(crearBoton(idioma.texto("configuracion.politica_ver"), "boton-descargar",
                        () => this.utilidades.obtenerJson("api/privacidad.php?accion=ver&version=" + version.version)
                            .then((respuesta) => abrirVisor(respuesta.politica.contenido))));
                    lista.appendChild(fila);
                });
                contenido.appendChild(lista);
                if (datos.pendientes.length === 0) {
                    contenido.appendChild(crearTexto(idioma.texto("configuracion.politica_todos")));
                } else {
                    const detalles = document.createElement("details");
                    detalles.className = "pendientes-politica";
                    const resumen = document.createElement("summary");
                    resumen.textContent = idioma.texto("configuracion.politica_pendientes", {n: datos.pendientes.length});
                    const personas = document.createElement("ul");
                    datos.pendientes.forEach((persona) => {
                        const elemento = document.createElement("li");
                        elemento.textContent = idioma.texto("configuracion.tutor_vencido", persona);
                        personas.appendChild(elemento);
                    });
                    detalles.append(resumen, personas);
                    contenido.appendChild(detalles);
                }
            }
            if (datos.faltan.length > 0) {
                contenido.appendChild(crearTexto(idioma.texto("configuracion.politica_faltan", {
                    campos: datos.faltan.map((campo) => idioma.texto("configuracion.campo_" + campo)).join(", ")
                }), "aviso-copias"));
                return;
            }
            contenido.appendChild(crearBoton(idioma.texto("configuracion.politica_revisar"), "boton-crear",
                () => revisar(datos.versiones.length === 0)));
        }).catch((error) => {
            contenido.textContent = error.message;
        });

        // Al guardar los datos del grupo cambia el borrador: se vuelve a cargar y se cierra el
        // que estuviera abierto. Si ya no se está en Configuración, se deja de escuchar.
        const alCambiar = () => {
            if (!bloque.isConnected) {
                window.removeEventListener("configuracion-actualizada", alCambiar);
                return;
            }
            visor.hidden = true;
            cargar();
        };
        window.addEventListener("configuracion-actualizada", alCambiar);
        cargar();
        return bloque;
    }

    // Enlace de descarga de la copia de seguridad en JSON.
    // El servidor comprueba que el usuario es administrador.
    // E-41 (parte 2): álbum de fotos con contraseña para entrar a la galería sin cuenta desde la
    // pantalla de acceso. La contraseña nunca vuelve del servidor: solo si tiene y cuándo se cambió.
    crearBloqueAlbum() {
        const bloque = this.crearCaja(idioma.texto("configuracion.album"));
        const ayuda = document.createElement("p");
        ayuda.textContent = idioma.texto("configuracion.album_ayuda");
        const estado = document.createElement("p");
        estado.className = "estado-album";
        estado.textContent = idioma.texto("comun.cargando");

        const campoActivo = document.createElement("div");
        campoActivo.className = "campo";
        const etiquetaActivo = document.createElement("label");
        etiquetaActivo.htmlFor = "config-album-activo";
        etiquetaActivo.textContent = idioma.texto("configuracion.album_activo");
        const activo = document.createElement("input");
        activo.type = "checkbox";
        activo.id = "config-album-activo";
        campoActivo.append(etiquetaActivo, activo);

        const campoContrasena = document.createElement("div");
        campoContrasena.className = "campo";
        const etiquetaContrasena = document.createElement("label");
        etiquetaContrasena.htmlFor = "config-album-contrasena";
        etiquetaContrasena.textContent = idioma.texto("configuracion.album_contrasena");
        const contrasena = document.createElement("input");
        contrasena.type = "password";
        contrasena.id = "config-album-contrasena";
        // Para que el navegador no la rellene con la contraseña de la cuenta.
        contrasena.autocomplete = "new-password";
        const ayudaContrasena = document.createElement("small");
        ayudaContrasena.textContent = idioma.texto("configuracion.album_ayuda_contrasena");
        campoContrasena.append(etiquetaContrasena, verContrasena.poner(contrasena), ayudaContrasena);

        bloque.append(ayuda, estado, campoActivo, campoContrasena);
        const cargar = () => this.utilidades.obtenerJson("api/album.php?accion=configuracion").then((datos) => {
            activo.checked = datos.activo;
            contrasena.value = "";
            estado.textContent = datos.tiene_contrasena && datos.cambiada_en
                ? idioma.texto("configuracion.album_cambiada", {
                    fecha: idioma.fecha(String(datos.cambiada_en).substring(0, 10), {dateStyle: "long"})
                })
                : idioma.texto("configuracion.album_sin_contrasena");
        }).catch((error) => {
            estado.textContent = error.message;
        });
        cargar();
        bloque.appendChild(this.utilidades.crearAccionesGuardar(bloque, () => {
            verContrasena.ocultarTodas();
            return this.utilidades.enviarJson("api/album.php?accion=guardar", {
                activo: activo.checked,
                contrasena: contrasena.value
            }).then(cargar);
        }));
        return bloque;
    }

    crearBloqueCopia() {
        const bloque = document.createElement("div");
        bloque.className = "caja-configuracion vista-superficie";
        const titulo = document.createElement("h3");
        titulo.className = "titulo-configuracion";
        titulo.textContent = idioma.texto("configuracion.exportacion_json");
        const ayuda = document.createElement("p");
        ayuda.textContent = idioma.texto("configuracion.exportacion_json_ayuda");
        const enlace = document.createElement("a");
        enlace.href = "servicios/salida.php";
        enlace.className = "boton boton-descargar";
        enlace.textContent = idioma.texto("configuracion.descargar_json");
        bloque.append(titulo, ayuda, enlace);
        return bloque;
    }

    // Copias de seguridad completas (E-12): las genera server/copias/copia.php con cron.
    crearBloqueCopiasSeguridad() {
        const bloque = document.createElement("div");
        bloque.className = "caja-configuracion vista-superficie";
        const titulo = document.createElement("h3");
        titulo.className = "titulo-configuracion";
        titulo.textContent = idioma.texto("configuracion.copias");
        const ayuda = document.createElement("p");
        ayuda.textContent = idioma.texto("configuracion.copias_ayuda");
        const contenido = document.createElement("div");
        contenido.textContent = idioma.texto("comun.cargando");
        bloque.append(titulo, ayuda, contenido);

        this.utilidades.obtenerJson("api/copias.php?accion=listar").then((datos) => {
            contenido.replaceChildren();
            const aviso = (texto) => {
                const parrafo = document.createElement("p");
                parrafo.className = "aviso-copias";
                parrafo.textContent = texto;
                contenido.appendChild(parrafo);
            };
            if (!datos.carpeta_legible) {
                aviso(idioma.texto("configuracion.copias_sin_permiso"));
            }
            const ultima = datos.copias[0];
            if (!ultima) {
                aviso(idioma.texto("configuracion.copias_ninguna"));
            } else {
                const dias = (Date.now() - idioma.convertirFecha(ultima.fecha)) / 86400000;
                if (dias > 7) {
                    aviso(idioma.texto("configuracion.copias_antigua"));
                }
                if (!ultima.cifrada) {
                    aviso(idioma.texto("configuracion.copias_sin_cifrar_aviso"));
                }
            }
            const lista = document.createElement("ul");
            lista.className = "lista-copias";
            datos.copias.forEach((copia, indice) => {
                const elemento = document.createElement("li");
                const texto = document.createElement("span");
                texto.textContent = idioma.texto("configuracion.copia", {
                    fecha: idioma.fechaHora(copia.fecha),
                    tamano: idioma.numero(copia.tamano / 1048576, {
                        minimumFractionDigits: 1,
                        maximumFractionDigits: 1
                    }),
                    cifrado: idioma.texto(copia.cifrada ? "configuracion.cifrada" : "configuracion.sin_cifrar")
                });
                const enlace = document.createElement("a");
                enlace.className = "boton " + (indice === 0 ? "boton-descargar" : "boton-cancelar");
                enlace.href = "api/copias.php?accion=descargar&nombre=" + encodeURIComponent(copia.nombre);
                enlace.textContent = idioma.texto(indice === 0 ? "configuracion.descargar_ultima" : "configuracion.descargar");
                elemento.append(texto, enlace);
                lista.appendChild(elemento);
            });
            contenido.appendChild(lista);
            if (datos.registro.length > 0) {
                const detalles = document.createElement("details");
                const resumen = document.createElement("summary");
                resumen.textContent = idioma.texto("configuracion.registro_copias");
                const registro = document.createElement("pre");
                registro.className = "registro-copias";
                registro.textContent = datos.registro.join("\n");
                detalles.append(resumen, registro);
                contenido.appendChild(detalles);
            }
        }).catch((error) => {
            contenido.textContent = error.message;
        });
        return bloque;
    }

    // Editor de un catálogo. Todas las filas (y la cabecera) usan la misma rejilla para
    // que las columnas queden alineadas. tipo: «tipos», «secciones» o «categorias».
    crearEditorCatalogo(titulo, elementos, tipo) {
        // [campo, tipo de control]; el texto de cada columna es configuracion.columna_<campo>.
        const columnas = {
            tipos: [["codigo", "text"], ["nombre", "text"], ["color", "color"],
                ["hora_inicio", "time"], ["hora_fin", "time"],
                ["apertura_dias", "number"], ["cierre_horas", "number"]],
            secciones: [["codigo", "text"], ["nombre", "text"], ["color", "color"],
                ["edad_minima", "number"], ["edad_maxima", "number"]],
            categorias: [["codigo", "text"], ["nombre", "text"]]
        }[tipo].map(([campo, tipoCampo]) => [campo, idioma.texto("configuracion.columna_" + campo), tipoCampo]);
        const bloque = document.createElement("section");
        bloque.className = "bloque-catalogo";
        const encabezado = document.createElement("h3");
        encabezado.className = "titulo-configuracion";
        encabezado.textContent = titulo;
        const lista = document.createElement("div");
        lista.className = "lista-catalogo";
        lista.dataset.tipo = tipo;
        const cabecera = document.createElement("div");
        cabecera.className = "fila-catalogo cabecera-catalogo";
        [...columnas.map(([, texto]) => texto), idioma.texto("configuracion.activo"), ""].forEach((texto) => {
            const celda = document.createElement("span");
            celda.textContent = texto;
            cabecera.appendChild(celda);
        });
        lista.appendChild(cabecera);
        const añadir = (elemento = {}) => {
            const fila = document.createElement("div");
            fila.className = "fila-catalogo";
            columnas.forEach(([campo, texto, tipoCampo]) => {
                const control = document.createElement("input");
                control.type = tipoCampo;
                control.dataset.campo = campo;
                control.setAttribute("aria-label", texto);
                if (tipoCampo === "number") {
                    control.min = "0";
                    control.placeholder = campo === "apertura_dias" ? idioma.texto("configuracion.siempre")
                        : campo === "cierre_horas" ? idioma.texto("configuracion.al_terminar") : "";
                }
                if (tipoCampo === "text") {
                    control.placeholder = texto;
                }
                control.value = elemento[campo] ?? (tipoCampo === "color" ? "#64748b" : "");
                fila.appendChild(control);
            });
            const activo = document.createElement("label");
            const casilla = document.createElement("input");
            casilla.type = "checkbox";
            casilla.dataset.campo = "activo";
            casilla.checked = elemento.activo === undefined ? true : Boolean(Number(elemento.activo) || elemento.activo === true);
            activo.append(casilla, " " + idioma.texto("configuracion.activo"));
            const quitar = document.createElement("button");
            quitar.type = "button";
            quitar.className = "boton boton-borrar";
            quitar.textContent = idioma.texto("configuracion.quitar");
            // Quitar archiva (activo = 0) para conservar el histórico.
            quitar.onclick = () => {
                casilla.checked = false;
                fila.hidden = true;
                casilla.dispatchEvent(new Event("change", {bubbles: true}));
            };
            fila.append(activo, quitar);
            lista.appendChild(fila);
        };
        elementos.forEach(añadir);
        const nuevo = document.createElement("button");
        nuevo.type = "button";
        nuevo.className = "boton boton-anadir-catalogo";
        nuevo.textContent = idioma.texto("configuracion.anadir");
        nuevo.onclick = () => añadir();
        bloque.append(encabezado, lista, nuevo);
        if (tipo === "tipos") {
            const ayuda = document.createElement("p");
            ayuda.className = "ayuda-catalogo";
            ayuda.textContent = idioma.texto("configuracion.tipos_ayuda");
            bloque.appendChild(ayuda);
        }
        return bloque;
    }

    leerEditorCatalogo(bloque) {
        return Array.from(bloque.querySelectorAll(".fila-catalogo:not(.cabecera-catalogo)"))
            .map((fila, orden) => {
                const valor = (campo) => fila.querySelector(`[data-campo="${campo}"]`);
                const texto = (campo) => valor(campo) ? valor(campo).value.trim() : null;
                return {
                    codigo: texto("codigo"),
                    nombre: texto("nombre"),
                    color: texto("color"),
                    hora_inicio: texto("hora_inicio"),
                    hora_fin: texto("hora_fin"),
                    apertura_dias: texto("apertura_dias"),
                    cierre_horas: texto("cierre_horas"),
                    edad_minima: texto("edad_minima") || null,
                    edad_maxima: texto("edad_maxima") || null,
                    activo: valor("activo").checked,
                    orden
                };
            })
            .filter((elemento) => elemento.codigo && elemento.nombre);
    }
}
