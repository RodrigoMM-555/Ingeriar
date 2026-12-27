let tablaActual = "";
let vistaActual = "tabla";
let usuarioActual = null;

const entidadesOcultas = ["usuarios_educandos", "educandos_asistencias", "eventos"];

const formulario = new IngeriarFormulario({
    utilidades,
    alGuardar: function () {
        // E-48: formulario abierto desde una pantalla de la interfaz móvil.
        if (vistaActual === "movil") {
            return movil.repintar();
        }
        return vistaActual === "calendario"
            ? calendario.cargar("eventos")
            : tabla.cargar(tablaActual);
    }
});
const exportacion = new IngeriarExportacion({contenedor: "section"});
// E-48: capa de datos del cliente (public/nucleo/datos/). Las vistas de escritorio y las del
// móvil la comparten: piden a la API y calculan aquí, y solo dibujan en su clase.
// E-19: respuestas de asistencia hechas sin conexión, que se envían al volver.
const colaRespuestas = new IngeriarColaRespuestas({utilidades, url: "api/superapi.php?ruta=asistencia_tutor"});
// E-63: el servidor manda el bloque «Reuniones» del menú a quien puede entrar.
const datosReuniones = new IngeriarDatosReuniones({
    utilidades,
    usuario: () => usuarioActual.id,
    activas: () => (configuracion.configuracionActual?.grupos_menu || [])
        .some((grupo) => grupo.codigo === IngeriarReuniones.GRUPO_MENU)
});
const datosEventos = new IngeriarDatosEventos({
    utilidades,
    cola: colaRespuestas,
    reuniones: () => datosReuniones.paraCalendario()
});
const datosAsistencia = new IngeriarDatosAsistencia({utilidades});
const datosDocumentos = new IngeriarDatosDocumentos({utilidades});
const datosGaleria = new IngeriarDatosGaleria({utilidades});
const datosInicio = new IngeriarDatosInicio({utilidades});
const datosInventario = new IngeriarDatosInventario({utilidades});
const documentos = new IngeriarDocumentos({utilidades, datos: datosDocumentos});
const tabla = new IngeriarTabla({
    utilidades,
    formulario,
    exportacion,
    documentos
});
// E-86: borrado definitivo de un educando de baja (botón de su formulario de edición).
formulario.borradoEducando = new IngeriarBorradoEducando({utilidades, formulario});
// E-84: alta de un educando con su ficha de inscripción (botón de la tabla de educandos).
// E-85: también en la pantalla Educandos del móvil, que al terminar se repinta.
tabla.altaFicha = new IngeriarAltaFicha({
    utilidades,
    formulario,
    alTerminar: () => vistaActual === "movil" ? movil.repintar() : tabla.cargar("educandos")
});
const configuracion = new IngeriarConfiguracion({
    utilidades,
    menu: "#menu-usuario"
});
// E-19: avisos del usuario (menú, pantalla, notificaciones y su apartado de «Mis preferencias»).
const avisos = new IngeriarAvisos({utilidades, alAbrir: abrirAviso});
configuracion.avisos = avisos;
const graficas = DarkorangeGraficas;
// E-66: «Mis tareas» en el inicio del ordenador y del móvil.
const misTareas = {
    cargar: () => datosReuniones.misTareas(),
    crear: (tareas) => (movil ? movil.reuniones.piezas : reuniones).tareas.crearMias(tareas)
};
const dashboard = new IngeriarDashboard({
    utilidades,
    graficas,
    exportacion,
    datos: datosInicio,
    tareas: misTareas,
    // E-27: un pendiente del tutor abre la ventana de asistencia de su evento sobre el
    // dashboard; al cerrarla, el dashboard se recarga para quitar lo ya resuelto.
    alAbrirPendiente: function (eventoId) {
        return datosEventos.cargar()
            .then(() => {
                const evento = datosEventos.buscar(eventoId);
                if (!evento) {
                    throw new Error(idioma.texto("dashboard.evento_no_encontrado"));
                }
                formulario.alCerrar = () => {
                    if (vistaActual === "dashboard") {
                        dashboard.render({recargar: true});
                    }
                };
                return calendario.mostrarAsistencias(evento);
            })
            .catch((error) => alert(error.message));
    }
});
const calendario = new IngeriarCalendario({
    utilidades,
    formulario,
    documentos,
    datos: datosEventos,
    contenedor: "section"
});
// E-22 (parte 1): vista de asistencia de un evento, desde el botón «Asistencia» del calendario.
const asistenciaEvento = new IngeriarAsistenciaEvento({
    utilidades,
    dashboard,
    calendario,
    documentos,
    exportacion,
    datos: datosAsistencia,
    contenedor: "main > section",
    alVolver: function () {
        vistaActual = "calendario";
        calendario.cargar("eventos");
    }
});
// E-87: corregir una asistencia, en la ventana de los formularios (también desde el móvil).
const correccionAsistencia = new IngeriarCorreccionAsistencia({utilidades, formulario, datos: datosAsistencia});
asistenciaEvento.correccion = correccionAsistencia;
// E-88: documentación de los educandos de un evento, en un ZIP.
asistenciaEvento.descargaDocumentacion = new IngeriarDescargaDocumentacion({utilidades, formulario, datos: datosDocumentos});
// E-89: la documentación de los educandos en carpetas.
const documentacion = new IngeriarDocumentacion({
    utilidades,
    contenedor: "main > section",
    datos: datosDocumentos,
    documentos,
    descarga: asistenciaEvento.descargaDocumentacion
});
calendario.alVerAsistencia = function (evento) {
    vistaActual = "asistencia_evento";
    asistenciaEvento.mostrar(evento).catch((error) => alert(error.message));
};
const galeria = new IngeriarGaleria({
    utilidades,
    datosGaleria,
    datosEventos,
    contenedor: "main > section"
});
// E-48: interfaz móvil propia (public/movil/movil.js). Solo se crea si toca usarla; arranca
// en cargarEntidades(), cuando el menú de escritorio (que reutiliza) ya está hecho.
const movil = IngeriarMovil.elegida()
    ? new IngeriarMovil({utilidades, contenedor: "main > section"})
    : null;
if (movil) {
    // Agenda, evento, Responder (tutor) y Asistencia (monitor). Crear y editar eventos usa
    // el formulario de siempre (a pantalla completa en el móvil); al guardar se repinta la
    // pantalla móvil (vistaActual «movil», ver alGuardar del formulario).
    // Inicio: próximos eventos y lo del dashboard de cada uno.
    movil.inicio = new IngeriarMovilInicio({movil, utilidades, datosInicio, datosEventos, tareas: misTareas});
    movil.agenda = new IngeriarMovilAgenda({
        movil,
        utilidades,
        datosEventos,
        datosAsistencia,
        formularioEventos: {
            crear: function (fecha) {
                tablaActual = "eventos";
                vistaActual = "movil";
                formulario.mostrar(null, "id", {fecha});
            },
            editar: function (evento) {
                tablaActual = "eventos";
                vistaActual = "movil";
                formulario.mostrar(evento, "id");
            }
        }
    });
    movil.agenda.correccion = correccionAsistencia;
    // Lista y ficha de los educandos. La ventana de documentación completa es la de
    // escritorio (revisión con permisos, E-20, y circulares de las actividades).
    movil.educandos = new IngeriarMovilEducandos({
        movil,
        utilidades,
        datosEducandos: new IngeriarDatosEducandos({utilidades}),
        datosDocumentos,
        abrirDocumentacionCompleta: function (educando, alCerrar) {
            return tabla.mostrarDocumentosEducando(educando, {alCerrar})
                .catch((error) => alert(error.message));
        },
        // E-85: alta con ficha, en la misma ventana que el formulario.
        altaFicha: {
            puede: () => tabla.altaFicha.puede(),
            abrir: function () {
                tablaActual = "educandos";
                vistaActual = "movil";
                tabla.altaFicha.abrir();
            }
        },
        // E-58: el formulario de siempre, como el de eventos.
        formularioEducandos: {
            crear: function () {
                tablaActual = "educandos";
                vistaActual = "movil";
                formulario.mostrar(null, "id").catch((error) => alert(error.message));
            },
            editar: function (educando) {
                tablaActual = "educandos";
                vistaActual = "movil";
                formulario.mostrar(educando, "id").catch((error) => alert(error.message));
            }
        }
    });
    // Álbumes, fotos, visor y subida.
    movil.galeria = new IngeriarMovilGaleria({movil, utilidades, datosGaleria, datosEventos});
    // E-80: desde «Más», para quien tiene la pestaña de Reunión en su lugar.
    movil.vistasPropias.galeria = (zona) => movil.galeria.pintarAlbumes(zona);
    // E-89: documentación por carpetas, desde «Más»; cada carpeta es una pantalla.
    documentacion.abrirPantalla = (titulo, pintar) => movil.abrir({titulo, pintar});
    movil.vistasPropias.documentacion = (zona) => documentacion.pintarMovil(zona);
    // E-51: inventario por niveles, desde «Más». Los formularios son los del escritorio en
    // una instancia propia que, al guardar, repinta la pantalla móvil en vez de la vista.
    const inventarioMovil = new IngeriarMovilInventario({
        movil,
        datosInventario,
        formularios: new IngeriarInventario({
            utilidades,
            contenedor: "main > section",
            datos: datosInventario,
            alCambiar: () => movil.repintar()
        })
    });
    movil.vistasPropias.inventario = (zona) => inventarioMovil.pintarInicio(zona);
    // E-63: Reunión. Puntos y Actas usan la vista de escritorio hasta que tengan contenido (E-67).
    movil.reuniones = new IngeriarMovilReuniones({movil, utilidades, datos: datosReuniones});
    movil.vistasPropias.reunion = (zona) => movil.reuniones.pintarReunion(zona);
    ["puntos", "actas"].forEach((pantalla) => {
        movil.vistasPropias[pantalla] = (zona) => movil.reuniones.pintarArchivo(zona, pantalla);
    });
    // E-76: en Configuración, cada grupo es un paso más: Atrás vuelve al índice.
    configuracion.abrirCapa = (cerrar) => movil.abrirCapa(cerrar);
    // Mismo aviso que el menú de escritorio al salir de Configuración con cambios.
    movil.puedeSalir = function () {
        return !configuracion.hayCambiosSinGuardar() || confirm(idioma.texto("menu.salir_sin_guardar"));
    };
}
const facturas = new IngeriarFacturas({
    utilidades,
    contenedor: "main > section"
});
const inventario = new IngeriarInventario({
    utilidades,
    contenedor: "main > section",
    datos: datosInventario
});
const reuniones = new IngeriarReuniones({
    utilidades,
    datos: datosReuniones,
    contenedor: "main > section"
});
configuracion.apartadosReunion = reuniones.apartados;
// E-73: «Reunión de kraal» al crear un evento, en el calendario y en la agenda del móvil.
formulario.reunion = {
    puede: () => datosReuniones.activas() && reuniones.puedeGestionar(),
    abrir: (dia) => reuniones.crearReunion({dia, alCrear: () => formulario.alGuardar()})
};
calendario.alAbrirReunion = (id) => abrirAviso({destino: "reunion", reunion: id});
reuniones.alAbrirReunion = calendario.alAbrirReunion;

// Salir de Configuración con cambios sin guardar pide confirmación (E-18). Se escucha en
// la fase de captura para poder cancelar el clic antes de que cambie la vista.
document.addEventListener("click", (evento) => {
    const enlace = evento.target.closest("#entidades a, #modulos a");
    if (enlace && configuracion.hayCambiosSinGuardar() &&
        !confirm(idioma.texto("menu.salir_sin_guardar"))) {
        evento.preventDefault();
        evento.stopImmediatePropagation();
    }
}, true);
window.addEventListener("beforeunload", (evento) => {
    if (configuracion.hayCambiosSinGuardar()) {
        evento.preventDefault();
    }
});

window.addEventListener("configuracion-actualizada", () => {
    actualizarEnlacesReuniones();
    ordenarMenu(configuracion.configuracionActual?.orden_menu, configuracion.configuracionActual?.grupos_menu);
    movil?.rehacerPestanas();
    if (vistaActual === "tabla" && tablaActual) {
        tabla.cargar(tablaActual);
    } else if (vistaActual === "calendario") {
        calendario.cargar("eventos");
    }
});

function marcarEnlaceActivo(enlace) {
    document.querySelectorAll("#entidades a")
        .forEach(function (elemento) {
            elemento.classList.remove("activo");
        });
    enlace.classList.add("activo");
    // E-25: en el móvil el menú se mueve de lado; la vista abierta queda a la vista.
    enlace.scrollIntoView({block: "nearest", inline: "center"});
}

// E-25: en el móvil el menú de vistas se desplaza de lado. Mientras queden vistas a la
// derecha lleva la clase «hay-mas», y estilo.css desvanece su borde para indicarlo.
function indicarMasVistas() {
    const menu = document.querySelector("#entidades");
    const actualizar = () => menu.classList.toggle("hay-mas",
        menu.scrollLeft + menu.clientWidth < menu.scrollWidth - 2);
    menu.addEventListener("scroll", actualizar, {passive: true});
    window.addEventListener("resize", actualizar);
    new MutationObserver(actualizar).observe(menu, {childList: true});
    actualizar();
}

function crearEnlaceDashboard() {
    let enlace = document.createElement("a");
    enlace.href = "#";
    enlace.textContent = idioma.texto("menu.dashboard");
    enlace.dataset.clave = "dashboard";
    enlace.onclick = function (evento) {
        evento.preventDefault();
        marcarEnlaceActivo(enlace);
        vistaActual = "dashboard";
        utilidades.abrirPantalla(() => dashboard.render(), () => dashboard.render({recargar: true}));
    };
    document.querySelector("#entidades").appendChild(enlace);
    return enlace;
}

function crearEnlaceCalendario() {
    let enlace = document.createElement("a");
    enlace.href = "#";
    enlace.textContent = idioma.texto("menu.calendario");
    enlace.dataset.clave = "calendario";
    enlace.onclick = function (evento) {
        evento.preventDefault();
        marcarEnlaceActivo(enlace);
        vistaActual = "calendario";
        utilidades.abrirPantalla(() => calendario.cargar("eventos")).catch((error) => {
            document.querySelector("section").textContent = error.message;
        });
    };
    document.querySelector("#entidades").appendChild(enlace);
}

function crearEnlaceGaleria() {
    let enlace = document.createElement("a");
    enlace.href = "#";
    enlace.textContent = idioma.texto("menu.galeria");
    enlace.dataset.clave = "galeria";
    enlace.onclick = function (evento) {
        evento.preventDefault();
        marcarEnlaceActivo(enlace);
        vistaActual = "galeria";
        utilidades.abrirPantalla(() => galeria.cargar()).catch((error) => {
            document.querySelector("main > section").textContent = error.message;
        });
    };
    document.querySelector("#entidades").appendChild(enlace);
}

// Documentación de los educandos en carpetas (E-89), para quien ve la de todos.
function crearEnlaceDocumentacion() {
    if (!utilidades.tienePermiso("documentos.ver_todos")) {
        return;
    }
    let enlace = document.createElement("a");
    enlace.href = "#";
    enlace.textContent = idioma.texto("menu.documentacion");
    enlace.dataset.clave = "documentacion";
    enlace.onclick = function (evento) {
        evento.preventDefault();
        marcarEnlaceActivo(enlace);
        vistaActual = "documentacion";
        utilidades.abrirPantalla(() => documentacion.cargar()).catch((error) => {
            document.querySelector("main > section").textContent = error.message;
        });
    };
    document.querySelector("#entidades").appendChild(enlace);
}

// Vista de facturas en tablero (E-05), para quien puede subir o ver facturas.
function crearEnlaceFacturas() {
    if (!utilidades.tienePermiso("facturas.subir_propias") &&
        !utilidades.tienePermiso("facturas.ver_todas")) {
        return;
    }
    let enlace = document.createElement("a");
    enlace.href = "#";
    enlace.textContent = idioma.texto("menu.facturas");
    enlace.dataset.clave = "facturas";
    enlace.onclick = function (evento) {
        evento.preventDefault();
        marcarEnlaceActivo(enlace);
        vistaActual = "facturas";
        utilidades.abrirPantalla(() => facturas.cargar()).catch((error) => {
            document.querySelector("main > section").textContent = error.message;
        });
    };
    document.querySelector("#entidades").appendChild(enlace);
}

// Inventario y listas de material (E-04), para administradores y monitores.
function crearEnlaceInventario() {
    if (!utilidades.tienePermiso("inventario.gestionar")) {
        return;
    }
    let enlace = document.createElement("a");
    enlace.href = "#";
    enlace.textContent = idioma.texto("menu.inventario");
    enlace.dataset.clave = "inventario";
    enlace.onclick = function (evento) {
        evento.preventDefault();
        marcarEnlaceActivo(enlace);
        vistaActual = "inventario";
        utilidades.abrirPantalla(() => inventario.cargar()).catch((error) => {
            document.querySelector("main > section").textContent = error.message;
        });
    };
    document.querySelector("#entidades").appendChild(enlace);
}

// E-62: enlaces de Reuniones, si el servidor manda su bloque (interruptor encendido y permiso).
// Se rehacen al guardar Configuración, por si se ha cambiado el interruptor.
function actualizarEnlacesReuniones() {
    const menu = document.querySelector("#entidades");
    menu.querySelectorAll(":scope > a[data-fija]").forEach((enlace) => enlace.remove());
    if (!datosReuniones.activas()) {
        return;
    }
    IngeriarReuniones.PANTALLAS.forEach((pantalla) => {
        const enlace = document.createElement("a");
        enlace.href = "#";
        enlace.textContent = idioma.texto("menu." + pantalla);
        enlace.dataset.clave = pantalla;
        // No sale en el editor del menú: su bloque y su orden son fijos.
        enlace.dataset.fija = "1";
        enlace.onclick = function (evento) {
            evento.preventDefault();
            marcarEnlaceActivo(enlace);
            vistaActual = pantalla;
            datosReuniones.conPrecarga = true;
            utilidades.abrirPantalla(() => reuniones.cargar(pantalla)).catch((error) => {
                document.querySelector("main > section").textContent = error.message;
            });
        };
        menu.appendChild(enlace);
    });
}

function cargarModulos() {
    utilidades.obtenerJson("api/superapi.php?ruta=modulos")
        .then(function (datos) {
            let menu = document.querySelector("#modulos");

            datos.forEach(function (dato) {
                let enlace = document.createElement("a");
                let icono = document.createElement("span")
                icono.classList.add("icono-modulos")
                let texto = document.createElement("span")
                texto.textContent = utilidades.capitalizar(dato);
                icono.textContent = utilidades.capitalizar(dato).charAt(0)
                enlace.href = "#";
                enlace.onclick = function (evento) {
                    evento.preventDefault();
                    document.querySelectorAll("#modulos a")
                        .forEach(function (elemento) {
                            elemento.classList.remove("activo");
                        });
                    enlace.classList.add("activo");
                };
                enlace.appendChild(icono);
                enlace.appendChild(texto)
                menu.appendChild(enlace);
            });
        });
}

// Ordena el menú lateral según la lista guardada en Configuración («Menú de navegación»)
// o, si no hay, según IngeriarConfiguracion.ORDEN_MENU_PREDETERMINADO. Lo que no esté en la
// lista (una pantalla o tabla nueva) va al final, en el orden en que se creó.
// E-29 (parte 2): primero las entradas sin comisión y después un bloque por comisión, con su título y en el orden de las
// comisiones (grupos_menu, del servidor). Dentro de cada bloque se respeta el orden guardado.
// Los títulos son elementos sueltos entre los enlaces, no los envuelven: así «#entidades > a»
// sigue dando todos los enlaces (el «Más» del móvil y el editor del orden lo usan). Un bloque
// solo sale si el usuario ve alguna de sus entradas.
function ordenarMenu(orden, grupos = []) {
    const lista = Array.isArray(orden) && orden.length
        ? orden
        : IngeriarConfiguracion.ORDEN_MENU_PREDETERMINADO;
    const menu = document.querySelector("#entidades");
    menu.querySelectorAll(":scope > .titulo-grupo-menu").forEach((titulo) => titulo.remove());
    const enlaces = Array.from(menu.querySelectorAll(":scope > a"));
    const posicion = (enlace) => {
        const indice = lista.indexOf(enlace.dataset.clave);
        return indice === -1 ? lista.length + enlaces.indexOf(enlace) : indice;
    };
    const grupoDe = new Map();
    (Array.isArray(grupos) ? grupos : []).forEach((grupo, indice) =>
        (grupo.entradas || []).forEach((clave) => grupoDe.set(clave, {...grupo, indice})));
    enlaces.sort((a, b) => posicion(a) - posicion(b));
    const sueltos = enlaces.filter((enlace) => !grupoDe.has(enlace.dataset.clave));
    sueltos.forEach((enlace) => {
        delete enlace.dataset.comision;
        delete enlace.dataset.nombreComision;
        menu.appendChild(enlace);
    });
    (Array.isArray(grupos) ? grupos : []).forEach((grupo) => {
        const delGrupo = enlaces.filter((enlace) => grupoDe.get(enlace.dataset.clave)?.codigo === grupo.codigo);
        if (delGrupo.length === 0) {
            return;
        }
        const titulo = document.createElement("p");
        titulo.className = "titulo-grupo-menu";
        titulo.textContent = grupo.nombre;
        menu.appendChild(titulo);
        delGrupo.forEach((enlace) => {
            enlace.dataset.comision = grupo.codigo;
            enlace.dataset.nombreComision = grupo.nombre;
            menu.appendChild(enlace);
        });
    });
    // E-50: cada enlace lleva delante su icono en una insignia redonda (una sola vez, aunque
    // el menú se vuelva a ordenar). El SVG no tiene texto: textContent sigue siendo el nombre.
    enlaces.filter((enlace) => !enlace.querySelector(".insignia-menu"))
        .forEach((enlace) => enlace.prepend(iconos.insigniaMenu(enlace.dataset.clave)));
}

function cargarEntidades(promesaConfiguracion) {
    Promise.all([
        utilidades.obtenerJson("api/superapi.php?ruta=entidades"),
        promesaConfiguracion.catch(() => null)
    ])
        .then(function ([datos, datosConfiguracion]) {
            let menu = document.querySelector("#entidades");

            datos.forEach(function (dato) {
                if (!entidadesOcultas.includes(dato)) {
                    let enlace = document.createElement("a");
                    enlace.textContent = utilidades.nombreTabla(dato);
                    enlace.dataset.clave = dato;
                    enlace.href = "#";
                    enlace.onclick = function (evento) {
                        evento.preventDefault();
                        tablaActual = dato;
                        marcarEnlaceActivo(enlace);
                        vistaActual = "tabla";
                        utilidades.abrirPantalla(() => tabla.cargar(dato)).catch((error) => {
                            const seccion = document.querySelector("main > section");
                            seccion.className = "vista vista-tabla";
                            seccion.innerHTML = "";
                            const mensaje = document.createElement("p");
                            mensaje.className = "aviso-error";
                            mensaje.textContent = idioma.texto("menu.error_cargar_tabla", {
                                tabla: enlace.textContent,
                                error: error.message
                            });
                            seccion.appendChild(mensaje);
                        });
                    };
                    menu.appendChild(enlace);
                }
            });

            if (datos.length > 0) {
                const enlaceDashboard = crearEnlaceDashboard();
                crearEnlaceCalendario();
                crearEnlaceGaleria();
                crearEnlaceDocumentacion();
                crearEnlaceInventario();
                crearEnlaceFacturas();
                actualizarEnlacesReuniones();
                ordenarMenu(datosConfiguracion?.orden_menu, datosConfiguracion?.grupos_menu);
                tablaActual = datos[0];
                precargarPantallas();
                if (movil) {
                    movil.iniciar(usuarioActual);
                    abrirConfiguracionSiToca();
                    return;
                }
                enlaceDashboard.classList.add("activo");
                vistaActual = "dashboard";
                // Cuando el inicio ya está pintado, para que no tape a Configuración.
                dashboard.render().then(abrirConfiguracionSiToca, abrirConfiguracionSiToca);
            }
        });
}

// E-79: con el inicio ya a la vista, se pide lo de las pantallas que más se abren. Con el ahorro de datos
// del móvil encendido, no.
function precargarPantallas() {
    if (navigator.connection?.saveData) {
        return;
    }
    setTimeout(() => {
        const hay = (clave) => document.querySelector(`#entidades a[data-clave="${clave}"]`);
        utilidades.precargar([
            ...(hay("calendario") ? ["api/superapi.php?ruta=tabla&tabla=eventos"] : []),
            ...(hay("galeria") ? ["api/galeria.php?accion=listar"] : []),
            ...(datosReuniones.activas() ? ["calendario", "puntos&buscar=", "actas&buscar="]
                .map((accion) => "api/reuniones.php?accion=" + accion) : [])
        ]);
        if (datosReuniones.activas() && !datosReuniones.reunion) {
            datosReuniones.pedirReunion(null).then((datos) => datosReuniones.recordar(null, datos)).catch(() => {});
        }
    }, 1500);
}

// E-36: después de cambiar el idioma, la página se recarga y vuelve a Configuración.
function abrirConfiguracionSiToca() {
    if (IngeriarConfiguracion.debeAbrirse()) {
        (document.querySelector(".opcion-configuracion-movil")
            || document.querySelector(".opcion-configuracion"))?.click();
    }
}

// El menú se puede ensanchar arrastrando su borde; nunca queda más estrecho que lo que mide su contenido.
function crearRedimensionable(elemento) {
    const separador = document.createElement("div");
    separador.classList.add("separador-redimensionable");

    elemento.after(separador);

    separador.addEventListener("mousedown", function (evento) {
        evento.preventDefault();

        const inicioX = evento.clientX;
        const anchoInicial = elemento.offsetWidth;
        elemento.style.width = "";
        const minimo = elemento.offsetWidth;
        elemento.style.width = `${anchoInicial}px`;

        function mover(evento) {
            const nuevoAncho = anchoInicial + evento.clientX - inicioX;
            const maximo = Math.max(minimo, window.innerWidth / 2);

            elemento.style.width = `${Math.min(maximo, Math.max(minimo, nuevoAncho))}px`;
        }

        function soltar() {
            document.removeEventListener("mousemove", mover);
            document.removeEventListener("mouseup", soltar);
        }

        document.addEventListener("mousemove", mover);
        document.addEventListener("mouseup", soltar);
    });
}

// E-79: botón al final del menú para dejar solo los iconos. Se recuerda en este navegador. El nombre de cada
// entrada sigue en el enlace (lo leen los lectores de pantalla) y sale al pasar por encima.
function crearMinimizarMenu() {
    const CLAVE = "ingeriar.menu_minimizado";
    const menu = document.querySelector("#entidades");
    const boton = document.createElement("button");
    boton.type = "button";
    boton.className = "boton-minimizar-menu";
    const insignia = document.createElement("span");
    insignia.className = "insignia-menu";
    const texto = document.createElement("span");
    boton.append(insignia, texto);
    const poner = (minimizado) => {
        menu.classList.toggle("minimizado", minimizado);
        iconos.ponerEn(insignia, minimizado ? "siguiente" : "anterior");
        texto.textContent = idioma.texto(minimizado ? "menu.ampliar" : "menu.minimizar");
        boton.setAttribute("aria-expanded", String(!minimizado));
        ponerTitulos();
    };
    const ponerTitulos = () => menu.querySelectorAll(":scope > a, :scope > button").forEach((entrada) => {
        entrada.title = menu.classList.contains("minimizado") ? entrada.textContent : "";
    });
    let guardado = false;
    try {
        guardado = localStorage.getItem(CLAVE) === "1";
    } catch (error) {
        guardado = false;
    }
    menu.appendChild(boton);
    poner(guardado);
    // Las entradas llegan después, y se rehacen al guardar Configuración.
    new MutationObserver(ponerTitulos).observe(menu, {childList: true});
    boton.addEventListener("click", () => {
        const minimizado = !menu.classList.contains("minimizado");
        poner(minimizado);
        try {
            localStorage.setItem(CLAVE, minimizado ? "1" : "0");
        } catch (error) {
            // Sin almacenamiento, dura hasta recargar.
        }
    });
}

function iniciarAplicacion() {
    // E-36: los textos se cargan antes de pintar nada. Si el fichero de idioma no llega, la
    // aplicación sigue y muestra las claves, en lugar de mandar al usuario al login.
    idioma.cargar()
        .catch(() => {})
        .then(() => utilidades.obtenerJson("api/superapi.php?ruta=usuario_actual"))
        // E-36 (parte 2): el idioma elegido en la cuenta manda, también en otro dispositivo. Si
        // no ha elegido ninguno, se queda el de la página (el último de este navegador o el del grupo).
        .then((datos) => {
            const elegido = datos.usuario?.idioma;
            if (!elegido) {
                return datos;
            }
            idioma.recordar(elegido);
            return elegido === idioma.codigo
                ? datos
                : idioma.cargar(elegido).catch(() => {}).then(() => datos);
        })
        .then((datos) => {
            usuarioActual = datos.usuario;
            calendario.establecerUsuario(usuarioActual);
            const nombreCompleto = [
                usuarioActual.nombre,
                usuarioActual.apellidos
            ].filter(Boolean).join(" ");
            document.querySelector("#usuario-actual").textContent =
                nombreCompleto;
            document.querySelector("#rol-actual").textContent =
                utilidades.nombreCargos(usuarioActual);
            document.querySelector("#avatar-usuario").textContent =
                (usuarioActual.nombre || "?").charAt(0).toUpperCase();
            const promesaConfiguracion = configuracion.cargar();
            cargarModulos();
            cargarEntidades(promesaConfiguracion);
            crearRedimensionable(document.querySelector("#entidades"));
            crearMinimizarMenu();
            // E-52: todos tienen «Mis preferencias»; los apartados del grupo exigen su permiso.
            configuracion.crearBoton();
            pwa.crearBotonInstalar("#menu-usuario");
            pwa.vigilarCola(colaRespuestas, usuarioActual.id);
            // Solo quien participa en reuniones puede tener texto de un acta.
            if (utilidades.tienePermiso("reuniones.participar")) {
                pwa.vigilarActas(datosReuniones, () => reuniones.ventanaBorradores());
            }
            avisos.iniciar(usuarioActual, "#menu-usuario");
            prepararCambioInterfaz();
        })
        .catch(() => {
            // Si ya se va a otra página (sesión caducada o política sin aceptar), no se cambia.
            if (!utilidades.saliendo) {
                window.location.href = "login.html";
            }
        });
}

// E-19: lleva a donde se resuelve un aviso. Los de las familias abren la respuesta del evento;
// el del responsable, la asistencia del evento; el resto, su vista (facturas, educandos).
const AVISOS_FAMILIA = ["plazo_abierto", "plazo_cierra", "falta_circular", "documento_corregir"];
function abrirAviso(aviso) {
    const familia = AVISOS_FAMILIA.includes(aviso.tipo);
    if (aviso.destino === "agenda" && aviso.evento) {
        if (movil) {
            return familia ? movil.agenda.abrirResponder(aviso.evento) : movil.agenda.abrirAsistencia(aviso.evento);
        }
        return datosEventos.cargar()
            .then(() => {
                const evento = datosEventos.buscar(aviso.evento);
                if (!evento) {
                    throw new Error(idioma.texto("dashboard.evento_no_encontrado"));
                }
                return familia ? calendario.mostrarAsistencias(evento) : calendario.alVerAsistencia(evento);
            })
            .catch((error) => alert(error.message));
    }
    // E-71: las tareas propias están en el inicio; una reunión se abre por su identificador.
    if (aviso.destino === "tareas") {
        return movil ? movil.mostrarPestana("inicio") : document.querySelector('#entidades a[data-clave="dashboard"]')?.click();
    }
    if (aviso.destino === "reunion") {
        datosReuniones.idReunion = aviso.reunion;
    }
    const enlace = document.querySelector(`#entidades a[data-clave="${aviso.destino}"]`);
    if (!movil) {
        enlace?.click();
        return;
    }
    if (aviso.destino === "educandos") {
        movil.mostrarPestana("educandos");
    } else if (enlace) {
        const propia = movil.vistasPropias[aviso.destino];
        if (propia) {
            movil.abrir({titulo: enlace.textContent, pintar: propia});
        } else {
            movil.abrirVista(enlace);
        }
    }
}

// E-45: menú del usuario. E-47: se abre con el botón de tres rayas y lleva Configuración (la
// añade configuracion.crearBoton(); desde E-52, para todos), la política de privacidad y salir. Se
// cierra con Escape (el foco vuelve al botón), con un clic fuera, al elegir una opción o al
// salir de él con el tabulador.
function prepararMenuUsuario() {
    const boton = document.querySelector("#boton-menu-usuario");
    const menu = document.querySelector("#menu-usuario");
    const cerrar = (devolverFoco) => {
        if (menu.hidden) {
            return;
        }
        menu.hidden = true;
        boton.setAttribute("aria-expanded", "false");
        if (devolverFoco) {
            boton.focus();
        }
    };
    boton.addEventListener("click", () => {
        if (!menu.hidden) {
            cerrar(false);
            return;
        }
        menu.hidden = false;
        boton.setAttribute("aria-expanded", "true");
        menu.querySelector("a, button").focus();
    });
    document.addEventListener("click", (evento) => {
        if (!evento.target.closest(".sesion-actual")) {
            cerrar(false);
        }
    });
    document.addEventListener("keydown", (evento) => {
        if (evento.key === "Escape" && !menu.hidden) {
            cerrar(true);
        }
    });
    menu.addEventListener("click", (evento) => {
        if (evento.target.closest("a, button")) {
            cerrar(false);
        }
    });
    menu.addEventListener("focusout", (evento) => {
        if (evento.relatedTarget && !evento.relatedTarget.closest(".sesion-actual")) {
            cerrar(false);
        }
    });
}

// E-48: desde el escritorio se puede volver a la interfaz móvil si la pantalla es estrecha o
// si antes se eligió el escritorio en el móvil.
function prepararCambioInterfaz() {
    if (movil) {
        return;
    }
    let guardada = null;
    try {
        guardada = localStorage.getItem(IngeriarMovil.CLAVE_INTERFAZ);
    } catch (error) {
        guardada = null;
    }
    if (guardada !== "escritorio" && !window.matchMedia("(max-width:700px)").matches) {
        return;
    }
    const boton = document.createElement("button");
    boton.type = "button";
    boton.className = "opcion-version-movil";
    boton.textContent = idioma.texto("movil.version_movil");
    boton.addEventListener("click", () => IngeriarMovil.cambiar("movil"));
    document.querySelector("#cerrar-sesion").before(boton);
}

prepararMenuUsuario();
indicarMasVistas();
iniciarAplicacion();
