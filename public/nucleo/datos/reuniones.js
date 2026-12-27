// E-62: capa de datos de las reuniones (sin HTML). La comparten el escritorio y el móvil. El
// servidor (api/reuniones.php) comprueba el interruptor y el permiso en cada petición.
class IngeriarDatosReuniones {
    constructor({utilidades}) {
        this.utilidades = utilidades;
    }

    // «reunion», «puntos» o «actas».
    cargar(pantalla) {
        return this.utilidades.obtenerJson("api/reuniones.php?accion=" + pantalla);
    }
}
