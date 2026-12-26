# Omephy
*A Hypermedia-first UI framework for building next-generation SPAs with PHP, Datastar, and native Web Components.*

--------------------------------
***generar aqui el AGENTS para los diferentes agentes/modelos ia***

---------------------------------
## Concepts ##

***paradigma to solve***
 *romper el paradigma, un parteaguas, inclinar la balanza,  movimiento hypermedia es espectacular, se debe  volver al origen, el server manda los datos al  cliente .   crear un nuevo modelo, un framework en este caso , en base a lo mejor ya existente (datastar + webcomponents) y demostrar (si fuera posible superar) que con estas tecnologias se puede hacer lo que hace el modelo lider de javascript: React. para desarrollar SPA de ultima generacion, ¿ se puede lograr eso?


***idea inicial***
*framework  para construir aplicaciones SPA filosofia hypermedia (replique funcionamiento dev, resultado practico experiancia de desarrollo de React   sin copiarlo exactamente tal cual )

 Datastar debe ser el único motor de reactividad y actualización del DOM, acompañado por un grupo mínimo de piezas estándar que cubran lo que Datastar no hace a propósito.
 
 ofrecerle al desarrollador el mismo resultado práctico de React (rutas limpias, layouts que no se destruyen, navegación instantánea, estado fluido y escapes para controles complejos) sin cargar su maquinaria interna.

El stack mínimo recomendado (sin piezas redundantes)

• Motor del servidor — PHP moderno + SDK oficial de Datastar: Se encarga de las rutas por archivos, los layouts anidados, los componentes con props y slots,  y la emisión de respuestas (datastar-patch-elements y datastar-patch-signals). Usar el SDK oficial para PHP te evita mantener a mano el formato exacto de los eventos SSE.
• Motor hypermedia en el cliente — Datastar (único dueño del DOM): Maneja las peticiones al servidor, las señales reactivas locales (data-signals) y el morphing del DOM. Aquí no conviene sumar HTMX ni Alpine.js ni Livewire porque duplicarían responsabilidades y pelearían por los mismos nodos.
• Navegación tipo SPA — APIs nativas del navegador (script propio mínimo): Datastar parcha elementos y señales, pero no gestiona por sí solo todo el ciclo de una SPA. Un archivo diminuto en JavaScript estándar usando History API (pushState / popstate) y la View Transitions API del navegador sincroniza la URL, los botones atrás/adelante, la posición del scroll y las animaciones entre rutas.
• Escapes de alta interactividad — Web Components estándar (solo bajo demanda): Para el pequeño porcentaje de pantallas que necesitan interacción continua a 60 FPS sin viajar al servidor (un lienzo de dibujo, arrastrar y soltar complejo o un editor de texto enriquecido), conviene encapsular librerías vanilla en Custom Elements nativos. Al vivir dentro de un nodo aislado que Datastar respeta, no contaminan el resto de la app.
• Estilos y empaquetado de recursos — CSS moderno + Vite (opcional): Puedes aprovechar CSS nativo (variables, @scope, @layer) y Tailwind v4 si quieres utilidades rápidas. Vite sirve para compilar estilos y las islas puntuales en desarrollo y producción, pero el servidor PHP sigue funcionando sin requerir Node.js en ejecución.

*Qué aporta cada capa al resultado final tipo React 

Capacidad final para quien desarrolla	Tecnología base	Por qué no hace falta más
Páginas, layouts anidados y componentes PHP (enrutador + componentes propios)	Sustituye el App Router  en un solo lenguaje.
Actualizaciones parciales y estado visual	Datastar	Unifica peticiones, señales locales y morphing del DOM.
Transiciones e historial tipo SPA	History API + View Transitions API	Son nativas del navegador y pesan cero dependencias externas.
Controles locales muy complejos	Web Components (islas aisladas)	Evitan meter React entero solo por un editor o un selector avanzado.
Estilos y recarga en desarrollo	CSS nativo / Tailwind v4 + Vite	Mantiene una experiencia de desarrollo ágil sin runtime JS en servidor.

La regla de oro para que el proyecto siga siendo liviano y fácil de enseñar es que Datastar sea la única librería obligatoria en el navegador: todo lo demás son estándares nativos de la web o código de servidor bajo tu control.

** micro-script nativo de navegación SPA (pushState, popstate y peticiones hacia rutas Datastar)
**contrato de aislamiento para Web Components para que el morphing de Datastar no reinicie su estado interno


