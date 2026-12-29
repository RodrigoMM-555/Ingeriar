// Sección Documentación (E-89): la documentación de los educandos en carpetas, como la galería:
// secciones → educandos → sus fichas y lo que han entregado en cada actividad. Las carpetas las
// forma el servidor con los datos (no se crean ni se mueven): aquí se ve, se descarga y se revisa (E-99).
// Entregar sigue en Educandos. En el móvil cada carpeta es una pantalla (abrirPantalla, codigo.js).
class IngeriarDocumentacion {
    // Carpeta de los educandos dados de baja (E-99). El asterisco no puede ser de una sección.
    static BAJAS = "*bajas";

    constructor({utilidades, contenedor, datos, datosAsistencia, documentos, descarga}) {
        this.utilidades = utilidades;
        this.contenedor = contenedor;
        this.datos = datos;
        // Revisión de las circulares y las autorizaciones de ausencia.
        this.datosAsistencia = datosAsistencia;
        // IngeriarDocumentos: estados e iconos iguales a los de la ventana de documentación.
        this.documentos = documentos;
        this.descarga = descarga;
        this.carpetas = {secciones: [], bajas: [], obligatorias: 0, fichas: []};
        this.ruta = {seccion: null, educando: null};
        this.abrirPantalla = null;
    }

    cargar() {
        return this.datos.carpetas().then((carpetas) => {
            this.carpetas = carpetas;
            this.ruta = {seccion: null, educando: null};
            this.render();
        });
    }

    render() {
        const seccion = document.querySelector(this.contenedor);
        seccion.className = "vista vista-galeria vista-documentacion";
        const titulo = document.createElement("h2");
        titulo.textContent = idioma.texto("menu.documentacion");
        const cabecera = document.createElement("div");
        cabecera.className = "cabecera-galeria";
        const contenido = document.createElement("div");
        contenido.className = "contenido-galeria";
        cabecera.append(titulo, this.crearDescarga(this.ruta));
        seccion.replaceChildren(cabecera, this.crearMigas(), contenido);
        this.pintarNivel(contenido, this.ruta);
    }

    // Pantalla del móvil: sin migas ni título, que ya están en su barra.
    pintarMovil(zona, ruta = {seccion: null, educando: null}) {
        this.datos.carpetas().then((carpetas) => {
            this.carpetas = carpetas;
            const contenido = document.createElement("div");
            contenido.className = "contenido-galeria";
            zona.replaceChildren(this.crearDescarga(ruta), contenido);
            zona.classList.add("documentacion-movil");
            this.pintarNivel(contenido, ruta);
        }).catch((error) => {
            zona.textContent = error.message;
        });
    }

    abrir(ruta, titulo) {
        if (this.abrirPantalla) {
            this.abrirPantalla(titulo, (zona) => this.pintarMovil(zona, ruta));
            return;
        }
        this.ruta = ruta;
        this.render();
    }

    buscarSeccion(codigo) {
        if (codigo === IngeriarDocumentacion.BAJAS) {
            return {codigo, nombre: idioma.texto("documentacion.bajas"), educandos: this.carpetas.bajas};
        }
        return this.carpetas.secciones.find((seccion) => seccion.codigo === codigo) || null;
    }

    buscarEducando(ruta) {
        return this.buscarSeccion(ruta.seccion)?.educandos.find((educando) => educando.id === ruta.educando) || null;
    }

    nombre(educando) {
        return educando.apellidos + ", " + educando.nombre;
    }

    pintarNivel(contenido, ruta) {
        const seccion = this.buscarSeccion(ruta.seccion);
        const educando = this.buscarEducando(ruta);
        if (educando) {
            this.pintarEducando(contenido, educando);
        } else if (seccion) {
            this.pintarCarpetas(contenido, seccion.educandos.map((suyo) => ({
                nombre: this.nombre(suyo),
                detalle: suyo.fecha_baja
                    ? idioma.texto("tabla.dado_de_baja", {fecha: idioma.fecha(suyo.fecha_baja)})
                    : idioma.texto("documentacion.fichas_entregadas", {n: suyo.entregadas, total: this.carpetas.obligatorias}),
                porRevisar: suyo.por_revisar,
                abrir: () => this.abrir({seccion: seccion.codigo, educando: suyo.id}, this.nombre(suyo))
            })));
        } else {
            const carpetas = [...this.carpetas.secciones];
            if (this.carpetas.bajas.length) {
                carpetas.push(this.buscarSeccion(IngeriarDocumentacion.BAJAS));
            }
            this.pintarCarpetas(contenido, carpetas.map((carpeta) => ({
                nombre: carpeta.nombre,
                detalle: idioma.texto("documentacion.educandos", {n: carpeta.educandos.length}),
                porRevisar: carpeta.educandos.reduce((suma, suyo) => suma + (suyo.por_revisar || 0), 0),
                abrir: () => this.abrir({seccion: carpeta.codigo, educando: null}, carpeta.nombre)
            })));
        }
    }

    pintarCarpetas(contenido, carpetas) {
        if (!carpetas.length) {
            contenido.appendChild(this.parrafo(idioma.texto("documentacion.vacia"), "sin-datos"));
            return;
        }
        const rejilla = document.createElement("div");
        rejilla.className = "rejilla-carpetas";
        carpetas.forEach((carpeta) => {
            const boton = document.createElement("button");
            boton.type = "button";
            boton.className = "carpeta-galeria vista-superficie";
            const icono = document.createElement("span");
            icono.className = "icono-carpeta";
            icono.setAttribute("aria-hidden", "true");
            const nombre = document.createElement("strong");
            nombre.textContent = carpeta.nombre;
            const detalle = document.createElement("span");
            detalle.textContent = carpeta.detalle;
            boton.append(icono, nombre);
            if (carpeta.porRevisar) {
                const pendientes = document.createElement("span");
                pendientes.className = "etiqueta-estado estado-pendiente pendientes-carpeta";
                pendientes.textContent = idioma.texto("documentos.resumen_por_revisar", {n: carpeta.porRevisar});
                boton.appendChild(pendientes);
            }
            boton.appendChild(detalle);
            boton.onclick = carpeta.abrir;
            rejilla.appendChild(boton);
        });
        contenido.appendChild(rejilla);
    }

    // Un educando: sus fichas (también las que faltan) y sus documentos de cada actividad, por rondas.
    pintarEducando(contenido, educando) {
        contenido.textContent = idioma.texto("comun.cargando");
        this.cargarEducando(contenido, educando).catch((error) => {
            contenido.textContent = error.message;
        });
    }

    cargarEducando(contenido, educando) {
        return Promise.all([this.datos.deEducando(educando.id), this.datos.deEventos(educando.id)]).then(([fichas, actividades]) => {
            // De uno dado de baja solo se ve y se descarga.
            const revisable = fichas.puede_revisar && !educando.fecha_baja;
            // Tras revisar se vuelve a pedir todo, sin vaciar la pantalla, y también los pendientes de las carpetas.
            const recargar = () => Promise.all([
                this.cargarEducando(contenido, educando),
                this.datos.carpetas().then((carpetas) => {
                    this.carpetas = carpetas;
                })
            ]);
            const rondas = new Map();
            actividades.forEach((documento) => {
                rondas.set(documento.ronda, [...(rondas.get(documento.ronda) || []), documento]);
            });
            contenido.replaceChildren(
                this.crearLista(idioma.texto("tabla.fichas"),
                    fichas.documentos.map((documento) => this.archivoFicha(documento, revisable, recargar)), "documentos.sin_documentos"),
                ...(actividades.length ? [] : [this.crearLista(idioma.texto("tabla.actividades", {n: 0}), [], "tabla.sin_actividades")]),
                ...Array.from(rondas, ([ronda, suyas]) => this.crearLista(
                    idioma.texto("documentacion.actividades_ronda", {ronda, n: suyas.length}),
                    suyas.map((documento) => this.archivoActividad(documento, educando, revisable, recargar))
                ))
            );
        });
    }

    // Mismos botones que en la ventana de documentación de Educandos.
    archivoFicha(documento, revisable, recargar) {
        const entrega = documento.entrega;
        // E-20: si la ficha recoge permisos, «correcto» abre debajo el panel para anotarlos.
        const panel = revisable && entrega && documento.permisos?.length
            ? this.documentos.crearPanelPermisos(documento, recargar)
            : null;
        return {
            nombre: documento.nombre,
            miniatura: this.documentos.miniaturaFicha(documento),
            estado: this.documentos.crearEstado(entrega),
            url: entrega ? "api/documentos.php?accion=ver&id=" + entrega.id : null,
            descarga: "&descargar=1",
            revision: revisable && entrega ? [
                this.documentos.crearBotonRevisar(documento, "revisado", recargar, panel),
                this.documentos.crearBotonRevisar(documento, "corregir", recargar)
            ] : [],
            panel
        };
    }

    archivoActividad(documento, educando, revisable, recargar) {
        const ausencia = documento.tipo === "ausencia";
        const estado = document.createElement("div");
        estado.className = "estado-inscripcion";
        const etiqueta = document.createElement("span");
        etiqueta.className = "etiqueta-estado estado-" + documento.estado;
        etiqueta.textContent = idioma.textoOpcional("documentos.estado_" + documento.estado, documento.estado);
        estado.append(etiqueta, this.parrafo(idioma.texto(ausencia ? "asistencia.ausencia" : "asistencia.circular") + " · " +
            idioma.fecha(documento.fecha_inicio.substring(0, 10)), "detalle-inscripcion"));
        if (documento.estado === "corregir" && documento.observaciones) {
            estado.appendChild(this.parrafo(documento.observaciones, "detalle-inscripcion"));
        }
        // La circular solo se abre y se revisa si el educando asiste (igual que en el servidor).
        const disponible = ausencia || documento.asiste;
        const crearBoton = (nuevo) => this.documentos.crearBotonRevision(nuevo, {
            nombre: documento.evento,
            estadoActual: documento.estado,
            observacionesActuales: documento.observaciones,
            enviar: (elegido, observaciones) => this.datosAsistencia.revisar(ausencia ? "revisar_ausencia" : "revisar_circular",
                documento.evento_id, educando.id, elegido, observaciones).then(recargar)
        });
        const tipo = ausencia ? "ausencia" : "entrega";
        const direccion = (cual) => "api/archivo.php?tipo=" + cual + "&evento=" + documento.evento_id + "&educando=" + educando.id;
        const url = disponible ? direccion(tipo) : null;
        return {
            nombre: documento.evento,
            miniatura: this.documentos.crearMiniatura(documento.evento, url,
                documento.vista ? direccion(ausencia ? "preview_ausencia" : "preview") : null),
            estado,
            url,
            descarga: "",
            revision: revisable && disponible ? [crearBoton("revisado"), crearBoton("corregir")] : [],
            panel: null
        };
    }

    crearLista(titulo, archivos, vacia) {
        // <div>: «section» lleva el relleno de las vistas.
        const bloque = document.createElement("div");
        bloque.className = "lista-documentacion";
        const encabezado = document.createElement("h3");
        encabezado.textContent = titulo;
        bloque.appendChild(encabezado);
        if (!archivos.length) {
            bloque.appendChild(this.parrafo(idioma.texto(vacia), "sin-datos"));
        }
        archivos.forEach((archivo) => {
            const fila = document.createElement("article");
            fila.className = "fila-documentacion vista-superficie";
            const nombre = document.createElement("strong");
            nombre.textContent = archivo.nombre;
            const iconosFila = document.createElement("div");
            iconosFila.className = "iconos-inscripcion";
            if (archivo.url) {
                const ver = this.documentos.enlaceIcono("ver", idioma.texto("asistencia.ver_documento", {documento: archivo.nombre}), archivo.url);
                ver.target = "_blank";
                ver.rel = "noopener";
                const descargar = this.documentos.enlaceIcono("descargar",
                    idioma.texto("asistencia.descargar_documento", {documento: archivo.nombre}), archivo.url + archivo.descarga);
                descargar.download = "";
                iconosFila.append(ver, descargar, ...archivo.revision);
            }
            fila.append(archivo.miniatura, nombre, archivo.estado, iconosFila);
            bloque.appendChild(fila);
            if (archivo.panel) {
                bloque.appendChild(archivo.panel);
            }
        });
        return bloque;
    }

    // Botón de descarga de lo que se está viendo, con el resumen de la última al lado.
    crearDescarga(ruta) {
        const zona = document.createElement("div");
        zona.className = "descarga-circulares";
        // La carpeta de los dados de baja no se descarga entera: solo la de cada uno.
        if (ruta.seccion === IngeriarDocumentacion.BAJAS && !ruta.educando) {
            return zona;
        }
        const aviso = document.createElement("span");
        aviso.className = "aviso-descarga";
        aviso.setAttribute("role", "status");
        const boton = document.createElement("button");
        boton.type = "button";
        boton.className = "boton boton-exportar";
        boton.textContent = idioma.texto(ruta.educando ? "documentacion.descargar_carpeta" : "documentacion.descargar_fichas");
        boton.disabled = !ruta.educando && !this.carpetas.secciones.length;
        const alTerminar = (texto) => {
            aviso.textContent = texto;
        };
        boton.onclick = () => this.descarga.abrir(ruta.educando
            ? {consulta: "zip_fichas&educando=" + encodeURIComponent(ruta.educando), alTerminar}
            : {
                consulta: "zip_fichas",
                documentos: this.carpetas.fichas.map((ficha) => ({clave: ficha.codigo, nombre: ficha.nombre, marcado: false})),
                secciones: this.carpetas.secciones.map((seccion) => [seccion.codigo, seccion.nombre]),
                seccion: ruta.seccion,
                alTerminar
            });
        zona.append(aviso, boton);
        return zona;
    }

    crearMigas() {
        // No se usa <nav> para no heredar los estilos del menú lateral.
        const migas = document.createElement("div");
        migas.className = "migas-galeria";
        migas.setAttribute("role", "navigation");
        migas.setAttribute("aria-label", idioma.texto("galeria.ubicacion"));
        const seccion = this.buscarSeccion(this.ruta.seccion);
        const educando = this.buscarEducando(this.ruta);
        const niveles = [
            {texto: idioma.texto("documentacion.todas"), ruta: {seccion: null, educando: null}},
            ...(seccion ? [{texto: seccion.nombre, ruta: {seccion: seccion.codigo, educando: null}}] : []),
            ...(educando ? [{texto: this.nombre(educando), ruta: this.ruta}] : [])
        ];
        niveles.forEach((nivel, indice) => {
            if (indice > 0) {
                const separador = document.createElement("span");
                separador.className = "separador-migas";
                separador.setAttribute("aria-hidden", "true");
                separador.appendChild(iconos.crear("siguiente"));
                migas.appendChild(separador);
            }
            const ultimo = indice === niveles.length - 1;
            const elemento = document.createElement(ultimo ? "span" : "a");
            elemento.textContent = nivel.texto;
            if (ultimo) {
                elemento.setAttribute("aria-current", "page");
            } else {
                elemento.href = "#";
                elemento.onclick = (evento) => {
                    evento.preventDefault();
                    this.abrir(nivel.ruta, nivel.texto);
                };
            }
            migas.appendChild(elemento);
        });
        return migas;
    }

    parrafo(texto, clase) {
        const parrafo = document.createElement("p");
        parrafo.className = clase;
        parrafo.textContent = texto;
        return parrafo;
    }
}
