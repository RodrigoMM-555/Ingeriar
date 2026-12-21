// E-48: capa de datos de la pantalla de inicio (dashboard): próximas actividades,
// cumpleaños, asistencias, facturas y, para el tutor, lo que tiene pendiente. Sin HTML.
class IngeriarDatosInicio {
    constructor({utilidades}) {
        this.utilidades = utilidades;
    }

    cargar() {
        return this.utilidades.obtenerJson("api/superapi.php?ruta=dashboard");
    }
}
