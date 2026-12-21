// E-48: capa de datos de la pantalla de inicio (dashboard): próximas actividades,
// cumpleaños, asistencias, facturas y, para el tutor, lo que tiene pendiente. Sin HTML.
class IngeriarDatosInicio {
    constructor({utilidades}) {
        this.utilidades = utilidades;
    }

    cargar() {
        return this.utilidades.obtenerJson("api/superapi.php?ruta=dashboard");
    }

    // E-48: cifras de la asistencia de un evento del dashboard ({evento, secciones}): totales y,
    // por sección (en el orden del catálogo), cuántos asisten de los convocados.
    static cifrasAsistencia(datos) {
        const total = {si: 0, no: 0, pendiente: 0, sinCircular: 0, convocados: 0};
        const secciones = Object.entries(datos.secciones || {}).map(([codigo, tramos]) => {
            const si = Number(tramos.asiste_entregada || 0) + Number(tramos.asiste_sin_circular || 0);
            const convocados = si + Number(tramos.pendiente || 0) + Number(tramos.no || 0);
            total.si += si;
            total.no += Number(tramos.no || 0);
            total.pendiente += Number(tramos.pendiente || 0);
            total.sinCircular += Number(tramos.asiste_sin_circular || 0);
            total.convocados += convocados;
            return {codigo, si, convocados};
        }).sort((a, b) => IngeriarDatosEducandos.ordenSeccion(a.codigo) - IngeriarDatosEducandos.ordenSeccion(b.codigo));
        return {...total, secciones};
    }
}
