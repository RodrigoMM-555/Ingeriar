// E-48: capa de datos de la galería. Sin HTML.
// E-41: la galería se ordena por ronda. Cada ronda tiene sus tipos de evento (con las fotos en
// franjas, una por evento y la de «sin evento concreto») y su carpeta «Drive» con subcarpetas:
// {ano, codigo, nombre, tipos: [{codigo, nombre, grupos: [{evento|null, fotos}]}],
//  drive: {carpetas: [{id, nombre, carpetas, fotos}], fotos} | null}
class IngeriarDatosGaleria {
    constructor({utilidades}) {
        this.utilidades = utilidades;
    }

    // Rondas con todo lo que tienen; la galería entera para quien tiene galeria.ver.
    listar() {
        return this.utilidades.obtenerJson("api/galeria.php?accion=listar");
    }

    // Para subir o mover (galeria.subir): rondas que se pueden elegir y tipos de evento.
    opciones() {
        return this.utilidades.obtenerJson("api/galeria.php?accion=opciones");
    }

    // Eventos de una ronda (año en que empieza), del más reciente al más antiguo.
    eventos(ronda) {
        return this.utilidades.obtenerJson("api/galeria.php?accion=eventos&ronda=" + encodeURIComponent(ronda))
            .then((datos) => datos.eventos || []);
    }

    // Sube las fotos al destino ({ronda, destino, tipo, evento, carpeta}) en tandas de
    // «tanda» fotos (el servidor no acepta más por petición). Cada foto es {archivo, subcarpeta}:
    // la subcarpeta es la ruta dentro del Drive al subir una carpeta entera. Avisa del avance con
    // alAvanzar(subidas, total). Si una tanda falla, se para: el error dice cuántas se subieron.
    subirEnTandas(destino, fotos, tanda, alAvanzar = () => {}) {
        let subidas = 0;
        const siguiente = () => {
            if (subidas >= fotos.length) {
                return Promise.resolve(subidas);
            }
            const datos = this.datosDestino(destino);
            fotos.slice(subidas, subidas + tanda).forEach((foto, indice) => {
                datos.append("fotos[" + indice + "]", foto.archivo, foto.archivo.name);
                datos.append("subcarpeta[" + indice + "]", foto.subcarpeta || "");
            });
            return this.utilidades.enviarFormulario("api/galeria.php?accion=subir", datos)
                .then((respuesta) => {
                    subidas += respuesta.subidas || 0;
                    alAvanzar(subidas, fotos.length);
                    return siguiente();
                })
                .catch((error) => {
                    error.subidas = subidas;
                    throw error;
                });
        };
        return siguiente();
    }

    borrar(datos) {
        return this.utilidades.enviarFormulario("api/galeria.php?accion=borrar", datos);
    }

    // Mueve fotos (ids) a otro destino.
    mover(ids, destino) {
        const datos = this.datosDestino(destino);
        ids.forEach((id) => datos.append("ids[]", id));
        return this.utilidades.enviarFormulario("api/galeria.php?accion=mover", datos);
    }

    // Carpetas del Drive: crear (ronda, padre, nombre), renombrar (id, nombre), mover (id,
    // padre; vacío = raíz) y borrar (id, solo vacía).
    carpeta(accion, campos) {
        const datos = new FormData();
        Object.entries(campos).forEach(([clave, valor]) => datos.append(clave, valor ?? ""));
        return this.utilidades.enviarFormulario("api/galeria.php?accion=" + accion + "_carpeta", datos);
    }

    datosDestino(destino) {
        const datos = new FormData();
        ["ronda", "destino", "tipo", "evento", "carpeta"].forEach((campo) => {
            datos.append(campo, destino[campo] ?? "");
        });
        return datos;
    }

    // Dirección de una foto (o de su descarga).
    static urlFoto(id, descargar = false) {
        return "api/galeria.php?accion=ver&id=" + encodeURIComponent(id) + (descargar ? "&descargar=1" : "");
    }

    // ---------- Recorridos de los datos listados ----------

    static buscarRonda(datos, ano) {
        return (datos.rondas || []).find((ronda) => ronda.ano === ano) || null;
    }

    static buscarTipo(ronda, codigo) {
        return (ronda?.tipos || []).find((tipo) => tipo.codigo === codigo) || null;
    }

    // Carpeta del Drive por id (null = la raíz del Drive de la ronda).
    static buscarCarpeta(ronda, id) {
        if (!ronda?.drive) {
            return null;
        }
        if (id === null) {
            return ronda.drive;
        }
        const buscar = (carpetas) => {
            for (const carpeta of carpetas) {
                if (carpeta.id === id) {
                    return carpeta;
                }
                const dentro = buscar(carpeta.carpetas);
                if (dentro) {
                    return dentro;
                }
            }
            return null;
        };
        return buscar(ronda.drive.carpetas || []);
    }

    // Ruta de carpetas desde la raíz del Drive hasta la del id: [{id, nombre}, …].
    static rutaCarpeta(ronda, id) {
        const buscar = (carpetas, camino) => {
            for (const carpeta of carpetas) {
                const paso = [...camino, {id: carpeta.id, nombre: carpeta.nombre}];
                if (carpeta.id === id) {
                    return paso;
                }
                const dentro = buscar(carpeta.carpetas, paso);
                if (dentro) {
                    return dentro;
                }
            }
            return null;
        };
        return id === null || !ronda?.drive ? [] : buscar(ronda.drive.carpetas || [], []) || [];
    }

    // Todas las carpetas del Drive de una ronda en orden, con su nivel: [{id, nombre, nivel}].
    static carpetasEnLista(ronda) {
        const lista = [];
        const recorrer = (carpetas, nivel) => carpetas.forEach((carpeta) => {
            lista.push({id: carpeta.id, nombre: carpeta.nombre, nivel});
            recorrer(carpeta.carpetas, nivel + 1);
        });
        recorrer(ronda?.drive?.carpetas || [], 0);
        return lista;
    }

    // Fotos de un tipo (todas sus franjas seguidas) o de una carpeta y sus subcarpetas.
    static fotosDeTipo(tipo) {
        return (tipo?.grupos || []).flatMap((grupo) => grupo.fotos);
    }

    static contarCarpeta(carpeta) {
        return (carpeta?.fotos || []).length +
            (carpeta?.carpetas || []).reduce((total, hija) => total + IngeriarDatosGaleria.contarCarpeta(hija), 0);
    }

    static contarRonda(ronda) {
        return (ronda.tipos || []).reduce((total, tipo) => total + IngeriarDatosGaleria.fotosDeTipo(tipo).length, 0) +
            IngeriarDatosGaleria.contarCarpeta(ronda.drive);
    }

    // Eventos de un tipo con fotos (las franjas que tienen evento).
    static eventosDeTipo(tipo) {
        return (tipo?.grupos || []).filter((grupo) => grupo.evento).length;
    }

    // ¿Es una imagen que acepta el servidor? Al subir una carpeta entera se saltan los demás archivos.
    static extensionValida(archivo) {
        return /\.(jpe?g|png|webp)$/i.test(archivo.name) ||
            ["image/jpeg", "image/png", "image/webp"].includes(archivo.type);
    }
}
