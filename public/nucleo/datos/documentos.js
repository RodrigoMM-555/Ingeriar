// E-48: capa de datos de la documentación de inscripción de los educandos. Sin HTML.
class IngeriarDatosDocumentos {
    constructor({utilidades}) {
        this.utilidades = utilidades;
    }

    // Documentos del educando: los que tocan, con su entrega y su revisión.
    deEducando(idEducando) {
        return this.utilidades.obtenerJson(
            "api/documentos.php?accion=educando&id=" + encodeURIComponent(idEducando));
    }

    // Resumen para la ficha: obligatorios entregados de los que tocan.
    static resumen(documentos) {
        const obligatorios = documentos.filter((documento) => documento.obligatorio);
        return {
            obligatorios: obligatorios.length,
            entregados: obligatorios.filter((documento) => documento.entrega).length
        };
    }

    subir(idEducando, codigo, archivo) {
        const datos = new FormData();
        datos.append("id_educando", idEducando);
        datos.append("codigo", codigo);
        datos.append("archivo", archivo);
        return this.utilidades.enviarFormulario("api/documentos.php?accion=subir", datos);
    }

    revisar(datos) {
        return this.utilidades.enviarFormulario("api/documentos.php?accion=revisar", datos);
    }

    // Entregas de un educando en los eventos (ventana de la tabla de educandos).
    deEventos(idEducando) {
        return this.utilidades.obtenerJson(
            "api/superapi.php?ruta=educando_documentos&educando=" + encodeURIComponent(idEducando));
    }
}
