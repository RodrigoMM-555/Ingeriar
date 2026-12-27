// Sección Documentación (E-89): la documentación de los educandos en carpetas, como la galería:
// secciones → educandos → sus fichas y lo que han entregado en cada actividad. Las carpetas las
// forma el servidor con los datos (no se crean ni se mueven): aquí solo se ve y se descarga. Entregar
// y revisar sigue en Educandos. En el móvil cada carpeta es una pantalla (abrirPantalla, codigo.js).
class IngeriarDocumentacion {
    constructor({utilidades, contenedor, datos, documentos, descarga}) {
        this.utilidades = utilidades;
        this.contenedor = contenedor;
        this.datos = datos;
        // IngeriarDocumentos: estados e iconos iguales a los de la ventana de documentación.
        this.documentos = documentos;
        this.descarga = descarga;
        this.carpetas = {secciones: [], obligatorias: 0, fichas: []};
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
                detalle: idioma.texto("documentacion.fichas_entregadas", {n: suyo.entregadas, total: this.carpetas.obligatorias}),
                abrir: () => this.abrir({seccion: seccion.codigo, educando: suyo.id}, this.nombre(suyo))
            })));
        } else {
            this.pintarCarpetas(contenido, this.carpetas.secciones.map((carpeta) => ({
                nombre: carpeta.nombre,
                detalle: idioma.texto("documentacion.educandos", {n: carpeta.educandos.length}),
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
            boton.append(icono, nombre, detalle);
            boton.onclick = carpeta.abrir;
            rejilla.appendChild(boton);
        });
        contenido.appendChild(rejilla);
    }

    // Un educando: sus fichas (también las que faltan) y sus documentos de cada actividad.
    pintarEducando(contenido, educando) {
        contenido.textContent = idioma.texto("comun.cargando");
        Promise.all([this.datos.deEducando(educando.id), this.datos.deEventos(educando.id)]).then(([fichas, actividades]) => {
            contenido.replaceChildren(
                this.crearLista(idioma.texto("tabla.fichas"), fichas.documentos.map((documento) => ({
                    nombre: documento.nombre,
                    estado: this.documentos.crearEstado(documento.entrega),
                    url: documento.entrega ? "api/documentos.php?accion=ver&id=" + documento.entrega.id : null,
                    descarga: "&descargar=1"
                })), "documentos.sin_documentos"),
                this.crearLista(idioma.texto("tabla.actividades", {n: actividades.length}), actividades.map((documento) => {
                    const ausencia = documento.tipo === "ausencia";
                    return {
                        nombre: documento.evento,
                        estado: this.parrafo(idioma.texto(ausencia ? "asistencia.ausencia" : "asistencia.circular") + " · " +
                            idioma.fecha(documento.fecha_inicio.substring(0, 10)), "detalle-inscripcion"),
                        url: "api/archivo.php?tipo=" + (ausencia ? "ausencia" : "entrega") + "&evento=" + documento.evento_id +
                            "&educando=" + educando.id,
                        descarga: ""
                    };
                }), "tabla.sin_actividades")
            );
        }).catch((error) => {
            contenido.textContent = error.message;
        });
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
                iconosFila.append(ver, descargar);
            }
            fila.append(nombre, archivo.estado, iconosFila);
            bloque.appendChild(fila);
        });
        return bloque;
    }

    // Botón de descarga de lo que se está viendo, con el resumen de la última al lado.
    crearDescarga(ruta) {
        const zona = document.createElement("div");
        zona.className = "descarga-circulares";
        const aviso = document.createElement("span");
        aviso.className = "aviso-descarga";
        aviso.setAttribute("role", "status");
        const boton = document.createElement("button");
        boton.type = "button";
        boton.className = "boton boton-exportar";
        boton.textContent = idioma.texto(ruta.educando ? "documentacion.descargar_carpeta" : "documentacion.descargar_fichas");
        boton.disabled = !this.carpetas.secciones.length;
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
