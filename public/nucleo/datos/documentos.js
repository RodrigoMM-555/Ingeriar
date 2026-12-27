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

    // E-89: secciones con sus educandos y cuántas fichas han entregado.
    carpetas() {
        return this.utilidades.obtenerJson("api/documentos.php?accion=carpetas");
    }

    // E-88 y E-89: ZIP con documentación. consulta: lo que va tras «tipo=» en archivo.php; campos:
    // qué incluir y la contraseña. Devuelve {contenido, nombre, educandos, faltan}.
    descargarZip(consulta, campos) {
        const datos = new FormData();
        Object.entries(campos).forEach(([clave, valor]) => datos.append(clave, valor));
        return this.utilidades.pedir("api/archivo.php?tipo=" + consulta, {method: "POST", body: datos}).then((respuesta) => {
            if (!respuesta.ok) {
                return respuesta.text().then((mensaje) => {
                    throw new Error(mensaje || idioma.texto("asistencia.error_zip"));
                });
            }
            const archivo = (respuesta.headers.get("Content-Disposition") || "").match(/filename="([^"]+)"/);
            return respuesta.blob().then((contenido) => ({
                contenido,
                nombre: archivo ? archivo[1] : "documentacion.zip",
                educandos: Number(respuesta.headers.get("X-Documentos-Educandos") || 0),
                faltan: Number(respuesta.headers.get("X-Documentos-Faltan") || 0)
            }));
        });
    }
}
