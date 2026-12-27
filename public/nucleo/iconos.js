// E-50: iconos de la aplicación, dibujados aquí en SVG (rejilla de 24 × 24 y trazo de 2 px, que
// toma el color del texto). Sustituyen a los caracteres sueltos (⌂ ▦ ☺ ▣ ☰ ‹ › ×), que cada
// sistema dibujaba a su manera. Son decorativos: lo que hace cada botón lo dice su texto o su
// aria-label, por eso el SVG lleva aria-hidden.
class IngeriarIconos {
    static TRAZOS = {
        inicio: '<path d="M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z"/>',
        calendario: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        galeria: '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
        educandos: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.4-5.5 6.5-5.5s5.7 1.9 6.5 5.5"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.8c2 .7 3.2 2.5 3.5 5.2"/>',
        usuarios: '<circle cx="12" cy="8" r="4"/><path d="M4 21c.9-4 4-6.5 8-6.5s7.1 2.5 8 6.5"/>',
        facturas: '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
        inventario: '<path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z"/><path d="M3 7.5 12 12l9-4.5M12 12v9"/>',
        registro: '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M9 10h6M9 14h6M9 18h3"/>',
        tabla: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M3 15h18M9 10v10"/>',
        carpeta: '<path d="M3 19V5h6l2 3h10v11z"/>',
        mas: '<path d="M4 6h16M4 12h16M4 18h16"/>',
        cerrar: '<path d="M6 6l12 12M18 6 6 18"/>',
        anterior: '<path d="m15 5-7 7 7 7"/>',
        siguiente: '<path d="m9 5 7 7-7 7"/>',
        ordenar: '<path d="m8 9 4-4 4 4M8 15l4 4 4-4"/>',
        subir: '<path d="M12 19V5M6 11l6-6 6 6"/>',
        bajar: '<path d="M12 5v14M6 13l6 6 6-6"/>',
        anadir: '<path d="M12 5v14M5 12h14"/>',
        editar: '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13 7 4 4"/>',
        reunion: '<path d="M21 12a8 8 0 0 1-11.5 7.2L4 21l1.6-4.6A8 8 0 1 1 21 12z"/><path d="M9 10h6M9 14h4"/>',
        puntos: '<path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/>',
        actas: '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M9 12h6M9 16h6"/>',
        reloj: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        correcto: '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        mover: '<path d="M5 12h14M13 6l6 6-6 6"/>',
        devolver: '<path d="M19 12H5M11 6l-6 6 6 6"/>',
        tarea: '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M12 9v7M8.5 12.5h7"/>',
        adjuntar: '<path d="M20 11.5l-8.2 8.2a5 5 0 0 1-7.1-7.1l8.5-8.5a3.3 3.3 0 0 1 4.7 4.7l-8.5 8.5a1.7 1.7 0 0 1-2.4-2.4l7.8-7.8"/>',
        encuesta: '<path d="M4 20h16M7 16v-5M12 16V5M17 16V9"/>',
        ojo: '<path d="M2 12s3.6-6.5 10-6.5S22 12 22 12s-3.6 6.5-10 6.5S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        ojo_tachado: '<path d="M2 12s3.6-6.5 10-6.5S22 12 22 12s-3.6 6.5-10 6.5S2 12 2 12z"/><circle cx="12" cy="12" r="3"/><path d="M4 3l16 18"/>',
        borrar: '<path d="M4 7h16M9 7V4h6v3M6 7l1 14h10l1-14M10 11v6M14 11v6"/>'
    };

    // Icono de cada enlace del menú lateral (las vistas y las tablas, por su clave). Una tabla
    // sin icono propio lleva el de tabla.
    static DE_MENU = {
        dashboard: "inicio",
        calendario: "calendario",
        galeria: "galeria",
        facturas: "facturas",
        inventario: "inventario",
        educandos: "educandos",
        documentacion: "carpeta",
        usuarios: "usuarios",
        registro_accesos: "registro",
        reunion: "reunion",
        puntos: "puntos",
        actas: "actas"
    };

    // Un <svg> nuevo con el icono pedido; si no existe, el de tabla.
    crear(nombre) {
        const svg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
        svg.setAttribute("viewBox", "0 0 24 24");
        svg.setAttribute("fill", "none");
        svg.setAttribute("stroke", "currentColor");
        svg.setAttribute("stroke-width", "2");
        svg.setAttribute("stroke-linecap", "round");
        svg.setAttribute("stroke-linejoin", "round");
        svg.setAttribute("aria-hidden", "true");
        svg.setAttribute("focusable", "false");
        svg.classList.add("icono");
        // Los trazos son constantes de este archivo, nunca datos de fuera.
        svg.innerHTML = IngeriarIconos.TRAZOS[nombre] || IngeriarIconos.TRAZOS.tabla;
        return svg;
    }

    // Cambia el contenido de un botón por el icono (el botón ya tiene su aria-label).
    ponerEn(boton, nombre) {
        boton.replaceChildren(this.crear(nombre));
        return boton;
    }

    // Insignia redonda del menú lateral, delante del texto del enlace.
    insigniaMenu(clave) {
        const insignia = document.createElement("span");
        insignia.className = "insignia-menu";
        insignia.appendChild(this.crear(IngeriarIconos.DE_MENU[clave] || "tabla"));
        return insignia;
    }
}

const iconos = new IngeriarIconos();
