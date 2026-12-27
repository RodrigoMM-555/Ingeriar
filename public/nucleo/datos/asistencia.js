// E-48: capa de datos de la asistencia de un evento (quien ve todas: asistencia.ver_todas).
// Sin HTML. La usan la vista de asistencia del escritorio y la del móvil.
class IngeriarDatosAsistencia {
    constructor({utilidades}) {
        this.utilidades = utilidades;
    }

    // Evento, plazo, permisos de la vista y educandos convocados con su respuesta y sus documentos.
    cargar(idEvento) {
        return this.utilidades.obtenerJson(
            "api/superapi.php?ruta=asistencia_evento&evento=" + encodeURIComponent(idEvento));
    }

    // Cuántos asisten, no asisten o no han respondido, y cuántos de los que asisten no han
    // entregado la circular (si el evento la pide).
    static resumen(educandos, conCircular) {
        const resumen = {total: educandos.length, si: 0, no: 0, pendiente: 0, sinCircular: 0};
        educandos.forEach((educando) => {
            resumen[educando.asistencia] = (resumen[educando.asistencia] || 0) + 1;
            if (conCircular && educando.asistencia === "si" && !educando.circular_entregada) {
                resumen.sinCircular++;
            }
        });
        return resumen;
    }

    // Revisión de la circular o de la autorización de ausencia (E-22): accion es la de
    // documentos.php (revisar_circular, revisar_ausencia…).
    revisar(accion, idEvento, idEducando, estado, observaciones) {
        const datos = new FormData();
        datos.append("evento", idEvento);
        datos.append("educando", idEducando);
        datos.append("estado", estado);
        datos.append("observaciones", observaciones);
        return this.utilidades.enviarFormulario("api/documentos.php?accion=" + encodeURIComponent(accion), datos);
    }

    // E-87: corregir la respuesta en nombre de la familia y, si la hay, adjuntar su circular.
    corregir(idEvento, idEducando, estado, circular = null) {
        return this.utilidades.enviarJson("api/superapi.php?ruta=asistencia_corregir",
            {evento: idEvento, educando: idEducando, estado}).then(() => {
            if (!circular) {
                return null;
            }
            const datos = new FormData();
            datos.append("archivo", circular);
            return this.utilidades.enviarArchivo("api/archivo.php?tipo=entrega&evento=" + encodeURIComponent(idEvento) +
                "&educando=" + encodeURIComponent(idEducando), datos);
        });
    }

    // E-88: ZIP con la documentación de los educandos. Devuelve {contenido, nombre, educandos, faltan}.
    descargarZip(idEvento, {seccion, documentos, todos, contrasena}) {
        const datos = new FormData();
        datos.append("seccion", seccion);
        datos.append("documentos", documentos.join(","));
        datos.append("todos", todos ? "1" : "");
        datos.append("contrasena", contrasena);
        return this.utilidades.pedir("api/archivo.php?tipo=zip&evento=" + encodeURIComponent(idEvento), {
            method: "POST",
            body: datos
        }).then((respuesta) => {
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
