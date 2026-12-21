// E-48: capa de datos de la galería. Sin HTML.
class IngeriarDatosGaleria {
    constructor({utilidades}) {
        this.utilidades = utilidades;
    }

    // Rondas, eventos y fotos que el usuario puede ver.
    listar() {
        return this.utilidades.obtenerJson("api/galeria.php?accion=listar");
    }

    // Sube las fotos del formulario (evento y archivos); galeria.subir lo comprueba el servidor.
    subir(datos) {
        return this.utilidades.enviarFormulario("api/galeria.php?accion=subir", datos);
    }

    borrar(datos) {
        return this.utilidades.enviarFormulario("api/galeria.php?accion=borrar", datos);
    }

    // Dirección de una foto (o de su descarga).
    static urlFoto(id, descargar = false) {
        return "api/galeria.php?accion=ver&id=" + encodeURIComponent(id) + (descargar ? "&descargar=1" : "");
    }

    // Álbumes para el móvil: los eventos con fotos de cada ronda, del más reciente al más
    // antiguo, sin el nivel del tipo de evento. [{ronda, eventos: [{id, nombre, fecha_inicio, fotos}]}]
    static albumes(datos) {
        return (datos.rondas || []).map((ronda) => ({
            ronda: ronda.nombre,
            eventos: (ronda.tipos || []).flatMap((tipo) => tipo.eventos || [])
                .filter((evento) => (evento.fotos || []).length)
                .sort((a, b) => String(b.fecha_inicio).localeCompare(String(a.fecha_inicio)))
        })).filter((grupo) => grupo.eventos.length);
    }

    static buscarAlbum(datos, id) {
        return IngeriarDatosGaleria.albumes(datos).flatMap((grupo) => grupo.eventos)
            .find((evento) => String(evento.id) === String(id)) || null;
    }
}
