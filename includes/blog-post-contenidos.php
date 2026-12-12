<?php
return [
    'slug' => 'que-publicar-en-la-web-de-tu-negocio',
    'modified_date' => '2026-12-12',
    'title' => '¿Qué publicar en la web de tu negocio cuando no sabes qué escribir?',
    'seo_title' => 'Qué publicar en la web de tu negocio | Soto Digital',
    'summary' => 'Convierte las preguntas de tus clientes en páginas de servicio, artículos y casos prácticos. Empieza con un plan de cuatro publicaciones.',
    'category' => 'Marketing de contenidos',
    'service_url' => '/marketing-contenidos.php',
    'approved' => true,
    'video' => [
        'slug' => 'marketing-contenidos',
        'layout' => 'card', // Trial: compact horizontal card, only on this article for now.
        'title' => 'No publiques por publicar',
        'description' => 'Rebeca explica qué aporta el marketing de contenidos a tu web y cómo orientar cada publicación a quien puede necesitar tus servicios.',
    ],
    'takeaway' => 'Elige un servicio y anota las preguntas que recibes sobre él. Responde las dudas breves en la página del servicio, desarrolla las que necesitan más espacio en el blog y muestra cómo trabajas con un caso real. Con esas ideas puedes preparar las primeras cuatro publicaciones de tu web.',
    'sections' => [
        [
            'id' => 'preguntas-de-tus-clientes',
            'title' => '1. Empieza por las preguntas que ya te hacen',
            'html' => <<<'HTML'
<p>Abres el blog de tu negocio y te quedas mirando la página en blanco. Mientras tanto, por teléfono, correo o WhatsApp respondes una y otra vez a las mismas dudas. Ahí tienes temas que interesan a la gente que está valorando contratarte.</p>
<p>Elige un servicio que quieras dar a conocer. Durante una semana apunta las preguntas que recibes sobre precios, plazos, qué incluye el trabajo y qué necesita preparar el cliente. Escríbelas tal como te las hacen. «¿Puedo pedir presupuesto con fotos?» te da un punto de partida más concreto que «Ideas para hablar de mi taller».</p>
HTML,
        ],
        [
            'id' => 'elige-el-formato',
            'title' => '2. Decide qué merece una página, una pregunta frecuente o un artículo',
            'html' => <<<'HTML'
<ul>
    <li><strong>Página de servicio.</strong> Explica qué haces, para quién, cómo trabajas y qué información necesitas para preparar un presupuesto.</li>
    <li><strong>Pregunta frecuente.</strong> Resuelve una duda breve junto al servicio al que se refiere, como si atiendes con cita previa.</li>
    <li><strong>Artículo del blog.</strong> Desarrolla una pregunta que necesita ejemplos o varios pasos, como qué información enviar para que un taller pueda valorar un golpe.</li>
    <li><strong>Caso real.</strong> Cuenta qué necesitaba el cliente, qué trabajo hiciste y cómo quedó. Si tienes permiso para mostrar fotos, el antes y el después ayudan a entender el trabajo.</li>
</ul>
<p>Si tu web ya tiene una página que responde a esa pregunta, mejórala ahí. A veces basta con añadir una respuesta o aclarar un paso que siempre acabas explicando por teléfono.</p>
HTML,
        ],
        [
            'id' => 'ejemplo-taller',
            'title' => '3. Convierte una duda en algo que el cliente pueda usar',
            'html' => <<<'HTML'
<p>Imagina que en un taller preguntan a menudo «¿Cuánto tarda una reparación de chapa?». La respuesta puede explicar qué influye en el plazo, como el alcance del daño, la disponibilidad de piezas o la carga de trabajo del taller. Después puedes indicar qué información necesitas para dar una estimación ajustada al vehículo.</p>
HTML,
            'example_heading' => 'Así lo hacemos en Soto Carrocerías, nuestro taller',
            'example_paragraphs' => [
                'Soto Carrocerías es nuestro taller de chapa y pintura en Maliaño, con trayectoria desde 1985. Su comunicación se apoya en contenido real del día a día: vídeos y fotos del trabajo, de la técnica y del resultado de cada reparación.',
                'La web organiza esa información por servicios, como chapa y pintura, trabajo con aseguradoras o restauración de clásicos, y la conecta con la forma de pedir presupuesto. Preguntas como «¿Qué hago si me han dado un golpe?» encajan ahí como guía: qué fotos del daño ayudan, qué datos del vehículo hacen falta y cómo solicitar una valoración.',
            ],
            'example_links' => [
                ['label' => 'Ver el proyecto de Soto Carrocerías', 'url' => '/proyecto-soto-carrocerias.php'],
            ],
        ],
        [
            'id' => 'primer-mes-de-contenidos',
            'title' => '4. Prepara cuatro publicaciones para empezar',
            'html' => <<<'HTML'
<ul>
    <li><strong>Primera semana.</strong> Revisa la página de un servicio y aclara qué incluye y cómo pedir presupuesto.</li>
    <li><strong>Segunda semana.</strong> Añade las tres preguntas más repetidas junto a ese servicio.</li>
    <li><strong>Tercera semana.</strong> Escribe un artículo sobre la duda que requiere una explicación más larga.</li>
    <li><strong>Cuarta semana.</strong> Publica un caso autorizado que muestre cómo resolviste una necesidad relacionada.</li>
</ul>
<p>El mismo tema puede dar para un vídeo corto o una publicación en redes. Puedes grabar la respuesta a una sola pregunta y enlazar a la guía de tu web para quien necesite más detalle.</p>
HTML,
        ],
        [
            'id' => 'facilita-el-siguiente-paso',
            'title' => '5. Facilita el siguiente paso y comprueba qué dudas quedan',
            'html' => <<<'HTML'
<p>Si alguien termina de leer una guía sobre un servicio, dale un enlace para conocer ese servicio o pedir una valoración. Si después de publicar el artículo te siguen haciendo la misma pregunta, revisa si la respuesta se encuentra con facilidad y si explica lo que el cliente necesita saber. Si la web ya recibe visitas y faltan consultas, puedes seguir con estas <a href="/blog/mi-web-recibe-visitas-pero-no-contactos.php">comprobaciones para revisar el recorrido de contacto</a>.</p>
<p>En Soto Digital podemos ayudarte a convertir lo que sabes de tu negocio en <a href="/marketing-contenidos.php">textos para tu web y artículos para tu blog</a>. Cuéntanos qué servicio quieres dar a conocer y cuáles son las preguntas que más escuchas.</p>
HTML,
        ],
    ],
];
