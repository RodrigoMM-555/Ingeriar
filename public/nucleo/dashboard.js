class IngeriarDashboard {
    constructor({contenedor = "section", utilidades, graficas, exportacion, alAbrirPendiente = null, alAbrirFichas = null, datos = null, tareas = null}) {
        this.contenedor = typeof contenedor === "string"
            ? document.querySelector(contenedor)
            : contenedor;
        this.utilidades = utilidades;
        // E-48: capa de datos del inicio (IngeriarDatosInicio).
        this.datos = datos || new IngeriarDatosInicio({utilidades});
        // E-66: {cargar, crear}: las tareas de las reuniones de quien entra (codigo.js).
        this.tareas = tareas;
        this.graficas = graficas;
        this.exportacion = exportacion;
        // Abre la ventana de asistencia de un evento (la pone codigo.js con el calendario).
        this.alAbrirPendiente = alAbrirPendiente;
        // E-93: abre la documentación de un educando (una ficha por corregir).
        this.alAbrirFichas = alAbrirFichas;
        // E-39: id del evento cuya asistencia se ve en el dashboard (null: el primero).
        this.eventoAsistencia = null;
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

    // recargar: se vuelve a pintar el dashboard que ya se ve (p. ej., al cerrar la ventana
    // de asistencia de un pendiente). Se deja el contenido hasta tener los datos nuevos y se
    // cambia de una vez, en el mismo punto del scroll; antes se veía «Cargando…» un momento,
    // la página parpadeaba y volvía arriba.
    async render({recargar = false} = {}) {
        const desplazamiento = this.contenedor.scrollTop;
        if (!recargar) {
            // Al entrar se vuelve al primer evento; al recargar se queda el que se veía.
            this.eventoAsistencia = null;
            this.contenedor.innerHTML = "";
            // E-50: esqueleto de las tarjetas en lugar del texto «Cargando…»
            this.contenedor.appendChild(this.utilidades.crearEsqueleto("tarjetas"));
        }

        try {
            const [datos, tareas] = await Promise.all([this.cargarDatos(), this.tareas?.cargar() || []]);
            this.contenedor.className = "vista vista-dashboard";
            this.contenedor.innerHTML = "";
            this.renderCabecera(datos.rol);
            this.contenedor.appendChild(this.renderResumen(datos.resumen));
            if (tareas.length) {
                const bloque = document.createElement("section");
                bloque.className = "dashboard-bloque";
                const titulo = document.createElement("h3");
                titulo.textContent = idioma.texto("reuniones.mis_tareas");
                bloque.append(titulo, this.tareas.crear(tareas));
                this.contenedor.appendChild(bloque);
            }
            // Los bloques dependen de los permisos (E-13): aparecen si el servidor los envía.
            if (datos.asistencias_eventos) {
                this.contenedor.appendChild(
                    this.renderAsistenciasEventos(datos.asistencias_eventos)
                );
            }
            // Tutor: pendientes y calendario en dos bloques separados.
            if (datos.tutor) {
                this.contenedor.appendChild(this.renderPendientesTutor(datos.tutor.pendientes || []));
                this.contenedor.appendChild(this.renderCalendarioTutor(datos.mini_calendario || []));
            }
            if (datos.tesoreria) {
                this.contenedor.appendChild(this.renderFacturasTesoreria(datos.tesoreria));
            }
            if (recargar) {
                this.contenedor.scrollTop = desplazamiento;
            }
        } catch (error) {
            this.contenedor.innerHTML = "";

            const mensaje = document.createElement("p");
            mensaje.className = "sin-datos";
            mensaje.textContent =
                idioma.texto("dashboard.error_cargar", {error: error.message});
            this.contenedor.appendChild(mensaje);
        }
    }

    cargarDatos() {
        return this.datos.cargar();
    }

    renderCabecera(rol) {
        const cabecera = document.createElement("div");
        cabecera.className = "cabecera-dashboard";

        const exportacion = document.createElement("div");
        exportacion.className = "controles-exportacion";
        const formato = document.createElement("select");
        formato.className = "selector-exportacion";
        // Mismos textos que los controles de exportación de las tablas.
        formato.setAttribute("aria-label", idioma.texto("tabla.formato_exportacion"));
        [
            ["", idioma.texto("tabla.exportar_como")],
            ["imprimir", idioma.texto("exportacion.imprimir_pdf")],
            ["html", "HTML"],
            ["json", "JSON"],
            ["csv", "CSV"]
        ].forEach(([valor, texto]) => {
            const opcion = document.createElement("option");
            opcion.value = valor;
            opcion.textContent = texto;
            formato.appendChild(opcion);
        });
        const botonExportar = document.createElement("button");
        botonExportar.textContent = idioma.texto("tabla.exportar");
        botonExportar.className = "boton boton-exportar";
        exportacion.append(formato, botonExportar);
        this.exportacion.conectarControles(formato, botonExportar);

        const titulo = document.createElement("h2");
        titulo.textContent = idioma.texto("menu.dashboard");

        // Una descripción por rol; un rol sin la suya usa la general.
        const descripcion = document.createElement("p");
        descripcion.textContent = idioma.textoOpcional(
            "dashboard.descripcion_" + rol,
            idioma.texto("dashboard.descripcion")
        );

        const textos = document.createElement("div");
        textos.append(titulo, descripcion);
        // E-54: los controles solo si puede exportar.
        cabecera.appendChild(textos);
        if (this.utilidades.tienePermiso("informes.exportar")) {
            cabecera.appendChild(exportacion);
        }
        this.contenedor.appendChild(cabecera);
    }

    renderResumen(resumen = {}) {
        const zona = document.createElement("section");
        zona.className = "dashboard-bloque dashboard-resumen";
        const titulo = document.createElement("h3");
        titulo.textContent = idioma.texto("dashboard.proximas_actividades");
        zona.appendChild(titulo);
        // Próximo sábado, próxima acampada (con cuánto falta), próximo evento de otro
        // tipo y cumpleaños de la semana, de domingo a sábado.
        const evento = (dato, vacio, detalle) => dato
            ? [dato.nombre, detalle(dato)]
            : [vacio, ""];
        const fecha = (dato) => this.formatearFecha(dato.fecha_inicio);
        const cumpleanos = resumen.cumpleanos || [];
        const tarjetas = [
            [idioma.texto("dashboard.proximo_sabado"),
                ...evento(resumen.proximo_sabado, idioma.texto("dashboard.sin_sabados"), fecha)],
            [idioma.texto("dashboard.proxima_acampada"),
                ...evento(resumen.proxima_acampada, idioma.texto("dashboard.sin_acampadas"),
                    (dato) => this.tiempoHasta(dato.fecha_inicio))],
            [idioma.texto("dashboard.proximo_evento"),
                ...evento(resumen.proximo_otro, idioma.texto("dashboard.sin_otros_eventos"), fecha)],
            // Los tutores no reciben cumpleaños (null): su tarjeta no aparece.
            resumen.cumpleanos === null ? null : [
                idioma.texto("dashboard.cumpleanos_semana", {
                    desde: this.formatearDiaMes(resumen.semana_desde),
                    hasta: this.formatearDiaMes(resumen.semana_hasta)
                }),
                cumpleanos.length,
                cumpleanos.map((cumple) => idioma.texto("dashboard.cumpleanos_persona", {
                    nombre: cumple.nombre,
                    edad: cumple.edad,
                    fecha: this.formatearDiaMes(cumple.fecha)
                })).join(" · ") || idioma.texto("dashboard.sin_cumpleanos")
            ]
        ];
        tarjetas.filter(Boolean).forEach(([nombre, valor, detalle]) => {
            const tarjeta = document.createElement("article");
            tarjeta.className = "dashboard-info-tarjeta";
            tarjeta.innerHTML = `<strong></strong><b></b><span></span>`;
            tarjeta.querySelector("strong").textContent = nombre;
            tarjeta.querySelector("b").textContent = valor;
            tarjeta.querySelector("span").textContent = detalle;
            zona.appendChild(tarjeta);
        });
        return zona;
    }

    // Asistencias de los próximos eventos (E-39; antes, solo del próximo sábado): un anillo
    // doble con las secciones por dentro y, por fuera, sus tramos con los tonos de su color,
    // de claro a oscuro: asiste y ha entregado la circular, asiste sin entregarla, no ha
    // respondido y no asiste. Las flechas pasan de un evento a otro (hasta cinco).
    renderAsistenciasEventos(eventos = []) {
        const zona = document.createElement("section");
        zona.className = "dashboard-bloque dashboard-asistencias";
        if (eventos.length === 0) {
            const titulo = document.createElement("h3");
            titulo.textContent = idioma.texto("dashboard.asistencias_proximos");
            const mensaje = document.createElement("p");
            mensaje.textContent = idioma.texto("dashboard.sin_eventos_proximos");
            zona.append(titulo, mensaje);
            return zona;
        }
        let indice = Math.max(0, eventos.findIndex((datos) => datos.evento.id === this.eventoAsistencia));

        const cabecera = document.createElement("div");
        cabecera.className = "cabecera-asistencias";
        const crearFlecha = (clave, icono) => {
            const boton = document.createElement("button");
            boton.type = "button";
            boton.className = "boton boton-navegacion-calendario no-exportar";
            boton.setAttribute("aria-label", idioma.texto(clave));
            boton.title = idioma.texto(clave);
            iconos.ponerEn(boton, icono);
            // Con un solo evento no hay a dónde ir.
            boton.hidden = eventos.length === 1;
            return boton;
        };
        const anterior = crearFlecha("dashboard.evento_anterior", "anterior");
        const siguiente = crearFlecha("dashboard.evento_siguiente", "siguiente");
        const titulo = document.createElement("h3");
        cabecera.append(anterior, titulo, siguiente);
        const grafica = document.createElement("div");
        zona.append(cabecera, grafica);

        const mostrar = () => {
            const datos = eventos[indice];
            this.eventoAsistencia = datos.evento.id;
            titulo.textContent = idioma.texto("dashboard.asistencias_evento", {
                nombre: datos.evento.nombre,
                fecha: this.formatearFecha(datos.evento.fecha_inicio)
            });
            anterior.disabled = indice === 0;
            siguiente.disabled = indice === eventos.length - 1;
            grafica.replaceChildren(this.crearGraficaAsistencia(datos));
        };
        anterior.addEventListener("click", () => {
            indice--;
            mostrar();
        });
        siguiente.addEventListener("click", () => {
            indice++;
            mostrar();
        });
        mostrar();
        return zona;
    }

    // Gráfica de asistencia de un evento: anillo doble con las secciones dentro y sus tramos
    // fuera; al pulsar una sección se ve su detalle con los nombres de cada tramo. La usan el
    // dashboard y la vista de asistencia del evento (E-22), que pasa alCambiarSeccion para
    // filtrar su tabla (recibe el código de la sección, o null al volver a todas).
    crearGraficaAsistencia(datos, alCambiarSeccion = null) {
        const conCircular = Boolean(datos.evento.circular);
        const etiquetas = conCircular
            ? ["asiste_entrego", "asiste_sin_circular", "sin_responder", "no_asiste"]
                .map((clave) => idioma.texto("dashboard." + clave))
            : ["asiste", "sin_responder", "no_asiste"]
                .map((clave) => idioma.texto("dashboard." + clave));
        // Un solo anillo doble: secciones dentro y, por fuera, sus tramos con los tonos de su color.
        const codigos = this.ordenarSecciones(Object.keys(datos.secciones || {}));
        const grupos = codigos.map((seccion) => {
            const tramos = datos.secciones[seccion];
            const tonos = this.tonosSeccion(seccion);
            return {
                nombre: this.nombreSeccion(seccion),
                color: tonos[2],
                tonos: conCircular ? tonos : [tonos[0], tonos[2], tonos[3]],
                valores: conCircular
                    ? [tramos.asiste_entregada, tramos.asiste_sin_circular, tramos.pendiente, tramos.no]
                    : [tramos.asiste_entregada, tramos.pendiente, tramos.no]
            };
        });
        const tarjeta = document.createElement("article");
        tarjeta.className = "grafica-card vista-superficie";
        // Al pulsar una sección (en el anillo o en la tabla) se ve ampliada; «Todas» vuelve.
        const mostrarTodas = () => {
            tarjeta.replaceChildren();
            const ayuda = document.createElement("p");
            ayuda.className = "ayuda-grafica";
            ayuda.textContent = idioma.texto("dashboard.pulsa_seccion");
            tarjeta.appendChild(ayuda);
            const grafica = document.createElement("div");
            tarjeta.appendChild(grafica);
            this.graficas.crearAnilloAgrupado(grafica, grupos, etiquetas,
                idioma.texto("dashboard.educandos"), (indice) => {
                mostrarSeccion(indice);
                if (alCambiarSeccion) {
                    alCambiarSeccion(codigos[indice]);
                }
            });
        };
        const claves = conCircular
            ? ["asiste_entregada", "asiste_sin_circular", "pendiente", "no"]
            : ["asiste_entregada", "pendiente", "no"];
        const mostrarSeccion = (indice) => {
            const grupo = grupos[indice];
            const codigo = codigos[indice];
            const nombres = (datos.detalle || {})[codigo] || {};
            tarjeta.replaceChildren();
            const cabecera = document.createElement("div");
            cabecera.className = "cabecera-detalle-seccion";
            // Con una sola sección no hay vista general a la que volver.
            const volver = document.createElement("button");
            volver.hidden = grupos.length === 1;
            volver.type = "button";
            volver.className = "boton boton-cancelar no-exportar";
            volver.textContent = idioma.texto("dashboard.todas_secciones");
            volver.onclick = () => {
                mostrarTodas();
                if (alCambiarSeccion) {
                    alCambiarSeccion(null);
                }
            };
            const titulo = document.createElement("h4");
            const muestra = document.createElement("span");
            muestra.className = "muestra-color";
            muestra.style.background = grupo.color;
            titulo.append(muestra, grupo.nombre);
            cabecera.append(volver, titulo);
            const partes = etiquetas.map((etiqueta, posicion) => ({
                nombre: etiqueta,
                color: grupo.tonos[posicion],
                valor: grupo.valores[posicion],
                personas: nombres[claves[posicion]] || []
            }));
            const cuerpo = document.createElement("div");
            cuerpo.className = "detalle-seccion-sabado";
            cuerpo.appendChild(this.graficas.crearAnilloSimple(partes, idioma.texto("dashboard.educandos")));
            // Quién está en cada tramo (para saber a quién falta que responda o que entregue).
            // Arriba, un resumen con todos los tramos y su número; debajo, solo las listas de
            // los tramos que tienen a alguien, a todo el ancho y en tantas columnas como quepan.
            // Antes cada tramo vacío ocupaba una caja con «Nadie» y, si nadie había respondido,
            // una lista larguísima quedaba al lado de tres cajas vacías.
            const listas = document.createElement("div");
            listas.className = "tramos-seccion-sabado";
            const resumen = document.createElement("ul");
            resumen.className = "resumen-tramos";
            partes.forEach((parte) => {
                const elemento = document.createElement("li");
                elemento.classList.toggle("tramo-vacio", !parte.valor);
                const tono = document.createElement("span");
                tono.className = "muestra-color";
                tono.style.background = parte.color;
                const numero = document.createElement("strong");
                numero.textContent = String(parte.valor);
                elemento.append(tono, parte.nombre + " ", numero);
                resumen.appendChild(elemento);
            });
            listas.appendChild(resumen);
            partes.filter((parte) => parte.personas.length).forEach((parte) => {
                const tramo = document.createElement("section");
                tramo.className = "tramo-seccion-sabado";
                const encabezado = document.createElement("h5");
                const tono = document.createElement("span");
                tono.className = "muestra-color";
                tono.style.background = parte.color;
                encabezado.append(tono, idioma.texto("dashboard.tramo_numero", {
                    tramo: parte.nombre,
                    n: parte.valor
                }));
                const lista = document.createElement("ul");
                parte.personas.forEach((persona) => {
                    const elemento = document.createElement("li");
                    elemento.textContent = persona;
                    lista.appendChild(elemento);
                });
                tramo.append(encabezado, lista);
                listas.appendChild(tramo);
            });
            cuerpo.appendChild(listas);
            tarjeta.append(cabecera, cuerpo);
        };
        // E-22: con una sola sección (p. ej., un evento que solo convoca a una) se abre
        // directamente su detalle.
        if (grupos.length === 1) {
            mostrarSeccion(0);
        } else {
            mostrarTodas();
        }
        return tarjeta;
    }

    // Secciones en el orden del catálogo.
    ordenarSecciones(codigos) {
        let orden = [];
        try {
            orden = JSON.parse(document.documentElement.dataset.secciones || "[]")
                .map((seccion) => seccion.codigo);
        } catch (error) {
            orden = [];
        }
        const posicion = (codigo) => orden.includes(codigo) ? orden.indexOf(codigo) : orden.length;
        return codigos.sort((a, b) => posicion(a) - posicion(b));
    }

    // Color de cada sección: el de su catálogo (Configuración, E-18). Sin color, el del grupo.
    tonosSeccion(seccion) {
        let catalogo = [];
        try {
            catalogo = JSON.parse(document.documentElement.dataset.secciones || "[]");
        } catch (error) {
            catalogo = [];
        }
        const base = catalogo.find((elemento) => elemento.codigo === seccion)?.color ||
            getComputedStyle(document.documentElement).getPropertyValue("--color_corporativo").trim() ||
            "#8b0000";
        // De claro a oscuro: mezcla con blanco y después con negro.
        return [
            this.mezclarColor(base, "#ffffff", 0.6),
            this.mezclarColor(base, "#ffffff", 0.25),
            base,
            this.mezclarColor(base, "#000000", 0.45)
        ];
    }

    mezclarColor(color, otro, proporcion) {
        const rgb = (hex) => {
            const valor = hex.replace("#", "");
            const completo = valor.length === 3 ? valor.split("").map((c) => c + c).join("") : valor;
            return [0, 2, 4].map((posicion) => parseInt(completo.substring(posicion, posicion + 2), 16));
        };
        const [a, b] = [rgb(color), rgb(otro)];
        if (a.some(Number.isNaN)) {
            return color;
        }
        return "#" + a.map((componente, indice) => Math.round(componente + (b[indice] - componente) * proporcion)
            .toString(16).padStart(2, "0")).join("");
    }

    // Pendientes del tutor (2026-11-17): eventos con el plazo abierto de la sección de cada
    // educando en los que falta confirmar la asistencia o entregar o corregir un documento, y
    // las fichas de inscripción por corregir (E-93).
    // E-50: una fila de agenda por evento (como el calendario del trimestre): el día a la
    // izquierda, el evento y su plazo en el centro y un botón por educando a la derecha, con
    // la franja del color de su sección.
    renderPendientesTutor(pendientes) {
        const zona = document.createElement("section");
        zona.className = "dashboard-bloque dashboard-tutor";
        const titulo = document.createElement("h3");
        titulo.textContent = idioma.texto("dashboard.pendientes");
        zona.appendChild(titulo);
        if (!pendientes.length) {
            const vacio = document.createElement("p");
            vacio.className = "sin-datos";
            vacio.textContent = idioma.texto("dashboard.sin_pendientes");
            zona.appendChild(vacio);
            return zona;
        }
        // Una fila por evento (el servidor ya los envía ordenados por fecha).
        const eventos = new Map();
        pendientes.forEach((pendiente) => {
            // Una ficha no es de ningún evento: va en su propia fila, con el nombre del documento.
            const clave = pendiente.evento_id ?? "ficha-" + pendiente.documento;
            if (!eventos.has(clave)) {
                eventos.set(clave, []);
            }
            eventos.get(clave).push(pendiente);
        });
        const lista = document.createElement("div");
        lista.className = "lista-pendientes-tutor";
        eventos.forEach((delEvento) => {
            const primero = delEvento[0];
            const fila = document.createElement("article");
            fila.className = "fila-agenda fila-pendiente-tutor" +
                (primero.evento_id ? " " + this.utilidades.claseTipoEvento(primero.tipo) : "");
            const evento = document.createElement("div");
            evento.className = "evento-pendiente-tutor";
            const nombre = document.createElement("strong");
            nombre.textContent = primero.evento || primero.documento;
            evento.appendChild(nombre);
            // Hasta cuándo se puede responder (plazo del evento o de su tipo, E-18). Si
            // cierra en menos de dos días, en rojo.
            if (primero.cierra) {
                const cierra = document.createElement("span");
                const quedan = new Date(primero.cierra.replace(" ", "T")) - Date.now();
                cierra.className = "plazo-pendiente" + (quedan < 2 * 24 * 3600 * 1000 ? " plazo-cercano" : "");
                cierra.append(iconos.crear("reloj"), idioma.texto("dashboard.responde_antes", {
                    fecha: this.formatearDiaMes(primero.cierra),
                    hora: primero.cierra.substring(11, 16)
                }));
                evento.appendChild(cierra);
            }
            if (primero.circular) {
                const circular = document.createElement("span");
                circular.className = "etiqueta-pendiente etiqueta-circular";
                circular.textContent = idioma.texto("dashboard.necesita_circular");
                evento.appendChild(circular);
            }
            const hijos = document.createElement("div");
            hijos.className = "educandos-pendiente-tutor";
            delEvento.forEach((pendiente) => hijos.appendChild(this.fichaPendienteTutor(pendiente)));
            fila.append(primero.evento_id ? this.diaAgenda(primero.fecha) : this.iconoFicha(), evento, hijos);
            lista.appendChild(fila);
        });
        zona.appendChild(lista);
        return zona;
    }

    // E-93: en el sitio del día, el icono de documento.
    iconoFicha() {
        const icono = document.createElement("span");
        icono.className = "dia-agenda";
        icono.appendChild(iconos.crear("registro"));
        return icono;
    }

    // E-27: cada educando es un botón que abre la ventana de asistencia del evento, donde se
    // confirma la asistencia y se entrega la circular. Lleva el color de su sección.
    fichaPendienteTutor(pendiente) {
        const abrir = pendiente.evento_id
            ? this.alAbrirPendiente && (() => this.alAbrirPendiente(pendiente.evento_id))
            : this.alAbrirFichas && (() => this.alAbrirFichas(pendiente));
        const ficha = document.createElement(abrir ? "button" : "div");
        ficha.className = "pendiente-tutor color-seccion-" + pendiente.seccion;
        if (abrir) {
            ficha.type = "button";
            ficha.addEventListener("click", abrir);
        }
        const acciones = {
            confirmar: "dashboard.confirmar_asistencia_de",
            documentacion: "dashboard.entregar_circular_de",
            corregir: "dashboard.corregir_circular_de",
            corregir_ausencia: "dashboard.corregir_ausencia_de",
            corregir_ficha: "dashboard.corregir_ficha_de",
        };
        ficha.title = abrir
            ? idioma.texto(acciones[pendiente.motivo], {nombre: pendiente.educando})
            : pendiente.educando;
        const textos = document.createElement("span");
        textos.className = "textos-pendiente-tutor";
        // Dentro de una familia basta el nombre; el completo, al pasar el ratón.
        const educando = document.createElement("strong");
        educando.textContent = pendiente.nombre || pendiente.educando;
        const motivo = document.createElement("span");
        motivo.className = "motivo-pendiente" + (pendiente.motivo === "confirmar" ? "" : " motivo-falta");
        motivo.textContent = idioma.texto({
            confirmar: "dashboard.confirmar_asistencia",
            documentacion: "dashboard.falta_circular",
            corregir: "dashboard.circular_corregir",
            corregir_ausencia: "dashboard.ausencia_corregir",
            corregir_ficha: "dashboard.ficha_corregir",
        }[pendiente.motivo]);
        textos.append(educando, motivo);
        // E-22 (parte 2): qué ha pedido corregir el monitor.
        if (pendiente.observaciones) {
            const observaciones = document.createElement("span");
            observaciones.className = "observaciones-pendiente";
            observaciones.textContent = pendiente.observaciones;
            textos.appendChild(observaciones);
        }
        ficha.appendChild(textos);
        if (abrir) {
            ficha.appendChild(iconos.crear("siguiente"));
        }
        return ficha;
    }

    // Tesorería: dos columnas con las facturas por revisar y por pagar (mismos colores que
    // el tablero de facturas).
    renderFacturasTesoreria(tesoreria) {
        const zona = document.createElement("section");
        zona.className = "dashboard-bloque dashboard-tesoreria";
        const titulo = document.createElement("h3");
        titulo.textContent = idioma.texto("menu.facturas");
        zona.appendChild(titulo);
        const columnas = document.createElement("div");
        columnas.className = "columnas-tesoreria";
        [
            [idioma.texto("dashboard.pendientes_revisar"), tesoreria.por_revisar || [], "pendiente"],
            [idioma.texto("dashboard.pendientes_pagar"), tesoreria.por_pagar || [], "revisada"],
        ].forEach(([texto, facturas, estado]) => {
            const columna = document.createElement("section");
            columna.className = "columna-facturas columna-" + estado;
            const cabecera = document.createElement("h3");
            const total = facturas.reduce((suma, factura) => suma + Number(factura.precio), 0);
            cabecera.textContent = idioma.texto("dashboard.columna_facturas", {
                columna: texto,
                n: facturas.length,
                total: idioma.importe(total)
            });
            columna.appendChild(cabecera);
            // Se muestran las más antiguas; el resto se consulta en Facturas.
            const maximo = 8;
            facturas.slice(0, maximo).forEach((factura) => {
                const ficha = document.createElement("article");
                ficha.className = "tarjeta-factura factura-dashboard";
                const concepto = document.createElement("strong");
                concepto.textContent = factura.concepto;
                const importe = document.createElement("span");
                importe.className = "importe-factura-dashboard";
                importe.textContent = idioma.importe(factura.precio);
                const detalle = document.createElement("small");
                detalle.textContent = idioma.texto("dashboard.factura_detalle", {
                    responsable: factura.responsable,
                    fecha: this.formatearFecha(factura.fecha_compra)
                });
                ficha.append(concepto, importe, detalle);
                columna.appendChild(ficha);
            });
            if (facturas.length > maximo) {
                const resto = document.createElement("p");
                resto.className = "resto-facturas";
                resto.textContent = idioma.texto("dashboard.mas_facturas", {n: facturas.length - maximo});
                columna.appendChild(resto);
            }
            if (!facturas.length) {
                const vacio = document.createElement("p");
                vacio.className = "sin-datos";
                vacio.textContent = idioma.texto("dashboard.ninguna");
                columna.appendChild(vacio);
            }
            columnas.appendChild(columna);
        });
        zona.appendChild(columnas);
        return zona;
    }

    // Calendario del tutor: eventos de los próximos tres meses de las secciones de sus educandos.
    renderCalendarioTutor(eventos) {
        const zona = document.createElement("section");
        zona.className = "dashboard-bloque dashboard-tutor";
        const titulo = document.createElement("h3");
        titulo.textContent = idioma.texto("dashboard.proximos_meses");
        zona.appendChild(titulo);
        const calendario = document.createElement("div");
        calendario.className = "mini-calendario";
        // E-50: cada evento como una fila de agenda: el día en grande a la izquierda (con el
        // día de la semana y el mes) y el nombre con una franja del color de su tipo.
        eventos.forEach((evento) => {
            const fila = document.createElement("div");
            fila.className = "fila-agenda " + this.utilidades.claseTipoEvento(evento.tipo);
            const dia = this.diaAgenda(evento.fecha);
            const nombre = document.createElement("strong");
            nombre.className = "nombre-agenda";
            nombre.textContent = evento.nombre;
            fila.append(dia, nombre);
            calendario.appendChild(fila);
        });
        if (!eventos.length) {
            calendario.textContent = idioma.texto("dashboard.sin_eventos_meses");
        }
        zona.appendChild(calendario);
        return zona;
    }

    // E-50: el día de una fila de agenda: día de la semana, número en grande y mes.
    diaAgenda(fecha) {
        const valor = String(fecha).substring(0, 10);
        const dia = document.createElement("time");
        dia.className = "dia-agenda";
        dia.dateTime = valor;
        const semana = document.createElement("span");
        semana.textContent = idioma.fecha(valor, {weekday: "short"});
        const numero = document.createElement("b");
        numero.textContent = idioma.fecha(valor, {day: "numeric"});
        const mes = document.createElement("span");
        mes.textContent = idioma.fecha(valor, {month: "short"});
        dia.append(semana, numero, mes);
        return dia;
    }

    formatearFecha(valor) {
        return idioma.fecha(valor, {
            day: "2-digit",
            month: "2-digit",
            year: "numeric"
        });
    }

    // «dom 15/11»
    formatearDiaMes(valor) {
        if (!valor) {
            return "";
        }
        return idioma.fecha(String(valor).substring(0, 10),
            {weekday: "short", day: "2-digit", month: "2-digit"});
    }

    tiempoHasta(valor) {
        if (idioma.convertirFecha(valor) <= new Date()) {
            return idioma.texto("dashboard.ya_comenzado");
        }
        const dias = idioma.diasHasta(valor);
        return dias === 0 ? idioma.texto("dashboard.es_hoy")
            : idioma.texto("dashboard.faltan_dias", {n: dias, fecha: this.formatearFecha(valor)});
    }
}
