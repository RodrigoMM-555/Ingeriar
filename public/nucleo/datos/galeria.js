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
}
