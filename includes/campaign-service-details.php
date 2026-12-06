<?php
// Scope is agreed in the proposal; no invented prices, metrics or client results.
return (static function () {
$definitions = [
 'estrategia-digital'=>[
  [['Diagnóstico','Revisamos tu presencia digital, tus objetivos y los recursos disponibles.'],['Prioridades','Seleccionamos canales y acciones según tu momento y presupuesto.'],['Plan y seguimiento','Definimos qué hacer primero y cómo valorar el avance.']],
  [['¿Tengo que contratar varios servicios?','No. Podemos empezar por una necesidad concreta y proponer otros canales solo cuando tengan sentido.'],['¿Qué necesitáis para preparar la propuesta?','Tu actividad, objetivo, inversión orientativa y cuándo quieres empezar. Si tienes web o campañas, cuéntanos qué está funcionando y qué quieres mejorar.']]],
 'diseno-web'=>[
  [['Estructura y contenidos','Ordenamos servicios, mensajes y llamadas al contacto para que tu oferta se entienda.'],['Diseño y desarrollo','Preparamos una web adaptada a móvil y escritorio, con la identidad de tu negocio.'],['Publicación y alcance','Detallamos páginas, formularios, dominio, hosting y mantenimiento en la propuesta.']],
  [['¿Podéis renovar mi web actual?','Sí. Revisamos su estructura y tecnología para valorar qué se puede aprovechar y qué conviene rehacer.'],['¿Quién aporta los textos y las imágenes?','Acordamos qué materiales aportas y qué redacción, diseño o fotografía hay que preparar. Ese alcance se refleja en la propuesta.']]],
 'redes-sociales'=>[
  [['Estrategia editorial','Definimos público, mensajes y canales adecuados para tu actividad.'],['Contenido y calendario','Planificamos textos, imágenes y vídeos; acordamos formatos y frecuencia antes de empezar.'],['Gestión y revisión','Concretamos publicación, atención a mensajes y seguimiento en la propuesta.']],
  [['¿Cuántas publicaciones incluye?','La frecuencia y los formatos se acuerdan según tus objetivos y el contenido disponible; no hay un número fijo anunciado.'],['¿La publicidad está incluida?','La gestión de contenido y las campañas de pago son alcances distintos. Si recomendamos anuncios, detallamos honorarios e inversión publicitaria por separado.']]],
 'branding'=>[
  [['Posicionamiento de marca','Trabajamos qué te diferencia y cómo quieres que te reconozcan.'],['Identidad visual','Definimos logotipo, colores y tipografías según el alcance acordado.'],['Aplicaciones y entrega','Concretamos materiales, formatos y pautas de uso antes de diseñarlos.']],
  [['¿Necesito cambiar mi logotipo?','No necesariamente. Podemos revisar la identidad actual y valorar si conviene ajustarla o construir una nueva.'],['¿Qué archivos y materiales recibiré?','La propuesta recoge los entregables y formatos de uso, así como las aplicaciones y revisiones incluidas.']]],
 'chatgpt-ads'=>[
  [['Encaje y plan de prueba','Revisamos tu oferta, público, web y objetivos. Comprobamos las opciones y requisitos disponibles en la plataforma antes de recomendar la campaña.'],['Cuenta, anuncios y destino','Acordamos los accesos a tu cuenta publicitaria, los mensajes y la página de destino. La propuesta diferencia nuestros honorarios de la inversión en anuncios.'],['Medición y decisiones','Definimos qué consultas queremos medir y un periodo de revisión. Con los datos disponibles, valoramos si continuar, ajustar o detener la prueba.']],
  [['¿Pagar anuncios hace que ChatGPT recomiende mi empresa?','No. Los anuncios son espacios publicitarios diferenciados de las respuestas. Contratar una campaña no compra recomendaciones ni posiciones en las respuestas de ChatGPT.'],['¿Es adecuado para cualquier negocio?','No necesariamente. Revisamos el encaje y las condiciones de acceso, formatos y medición disponibles para tu cuenta y mercado. Si otro canal encaja mejor, te lo diremos.'],['¿Quién será titular de la cuenta publicitaria?','La cuenta será de tu empresa. Acordamos los permisos de gestión necesarios sin pedirte que compartas contraseñas por el formulario.'],['¿Podéis garantizar contactos o ventas?','No. Proponemos una prueba con un presupuesto acordado y criterios para valorar los resultados. No anunciamos cifras de rendimiento sin datos propios verificables.'],['¿Sois partners oficiales de OpenAI?','No nos presentamos como partners oficiales de OpenAI. Soto Digital ofrece preparación y gestión de campañas según las funcionalidades y condiciones de la plataforma.']]],
 'meta-ads'=>[
  [['Objetivo y audiencias','Definimos a quién dirigir los anuncios y qué acción queremos medir.'],['Mensajes y creatividades','Acordamos formatos y piezas para Instagram y Facebook alineados con tu oferta.'],['Medición y ajustes','Revisamos consultas y rendimiento según los datos disponibles, separando honorarios e inversión.']],
  [['¿Necesito cuentas de Instagram o Facebook?','Revisamos los perfiles y activos publicitarios de los que dispones y acordamos la preparación necesaria. No compartas contraseñas en el formulario.'],['¿Incluye la gestión diaria de redes?','No se presupone. Diferenciamos campañas de pago y gestión de contenido orgánico, aunque pueden formar parte de una estrategia conjunta.']]],
 'email-marketing'=>[
  [['Audiencia y planificación','Definimos destinatarios, objetivos y un calendario adecuado para tus comunicaciones.'],['Contenido y diseño','Preparamos mensajes y plantillas coherentes con tu marca.'],['Configuración y seguimiento','Acordamos plataforma, segmentación y métricas disponibles; sus licencias se detallan aparte cuando corresponda.']],
  [['¿Necesito tener una lista de contactos?','Podemos trabajar con tu base existente si dispones de una base jurídica adecuada para esos envíos. No compramos listas ni añadimos contactos sin revisar su procedencia.'],['¿Incluye automatizaciones?','Podemos plantearlas según tus necesidades. Los flujos, contenidos, plataforma y alcance se detallan en la propuesta.']]],
 'marketing-contenidos'=>[
  [['Temas y enfoque','Elegimos contenidos que respondan a las dudas de tu público y expliquen tu experiencia.'],['Redacción y formatos','Acordamos artículos, textos de servicios u otras piezas, su extensión y frecuencia.'],['Revisión y coherencia','Contrastamos la información con tu equipo y mantenemos una voz consistente.']],
  [['¿Tenéis experiencia en mi sector?','Cuéntanos tu actividad para valorar el encaje. Necesitaremos vuestra colaboración para contrastar información técnica y afirmaciones sobre el negocio.'],['¿Publicáis también el contenido?','Podemos incluir publicación y adaptación a distintos canales; se concreta antes de empezar. El contenido por sí solo no garantiza posiciones ni ventas.']]],
 'seo'=>[
  [['Revisión técnica','Analizamos estructura, rastreo y problemas que puedan dificultar el acceso al contenido.'],['Búsquedas y contenidos','Priorizamos términos relevantes y mejoras en páginas y textos.'],['Seguimiento progresivo','Definimos indicadores y revisamos la evolución orgánica con datos disponibles.']],
  [['¿Cuándo se notan los resultados del SEO?','Es un trabajo progresivo. Los plazos dependen del punto de partida, la competencia y las mejoras; no garantizamos una fecha ni una posición concreta.'],['¿SEO incluye pagar anuncios a Google?','No. SEO trabaja la visibilidad orgánica; la inversión en anuncios corresponde a campañas SEM y se plantea por separado.']]],
 'sem'=>[
  [['Intención de búsqueda','Seleccionamos servicios, palabras clave, zonas y exclusiones para orientar la inversión.'],['Anuncios y destino','Conectamos los mensajes del anuncio con una página y una acción de contacto claras.'],['Presupuesto y control','Acordamos inversión, conversiones y revisión del coste de las consultas cuando haya datos.']],
  [['¿En qué se diferencia del SEO?','SEM utiliza publicidad de pago en buscadores; SEO trabaja el posicionamiento orgánico de forma progresiva. Pueden complementarse según el objetivo.'],['¿Los honorarios incluyen el gasto publicitario?','Son conceptos separados. La propuesta diferencia el trabajo de gestión y el presupuesto destinado a la plataforma publicitaria.']]],
 'pantalla-led'=>[
  [
   ['Semana de lanzamiento','Una opción inicial para negocios de la zona. La promoción y sus condiciones se anunciarán cuando se confirme la apertura.'],
   ['Campaña de una semana','Para dar visibilidad a una oferta puntual, una inauguración o un evento con fecha.'],
   ['Campaña mensual','Para mantener visible tu negocio o una promoción durante un mes.'],
   ['Campaña trimestral','Para mantener presencia en Raos durante tres meses, por ejemplo durante una temporada comercial.'],
   ['Campaña mensual destacada','Una modalidad prevista con un anuncio más largo y mayor frecuencia de emisión.'],
   ['Campaña a medida','Para eventos, campañas de mayor duración o necesidades de calendario específicas.'],
  ],
  [
   ['¿Cuándo podré anunciarme?','El proyecto está en preparación. Puedes dejar tu interés y te informaremos cuando podamos concretar disponibilidad y condiciones.'],
   ['¿Cuánto dura cada anuncio y cuántas veces se verá?','Publicaremos la duración de las piezas, los horarios y la frecuencia de emisión cuando se defina la programación.'],
   ['¿Podéis preparar el anuncio?','Sí. Podemos valorar el diseño de una pieza nueva o la adaptación de tus materiales. Este trabajo se presupuesta por separado.'],
  ]],
];
$services=(static function(){return require __DIR__.'/campaign-services.php';})();$details=[];
foreach($definitions as $slug=>[$scope,$questions]){
 $items=[];foreach($scope as [$title,$text])$items[]=['title'=>$title,'text'=>$text];
 $faqs=[['question'=>'¿La propuesta es gratuita?','answer'=>'Sí. Revisamos los datos que nos aportas para preparar una propuesta. No obliga a contratar ni implica entregar un informe independiente.']];
 foreach($questions as [$question,$answer])$faqs[]=['question'=>$question,'answer'=>$answer];
 $faqs[]=['question'=>'¿Cuánto cuesta el servicio?','answer'=>'Preparamos un presupuesto según objetivos, entregables y alcance. El rango del cuestionario es orientativo, no una tarifa ni un presupuesto cerrado.'];
 // Lowercasing breaks brand names and acronyms, so those services get their heading spelled out.
 $headings=['estrategia-digital'=>'Qué trabajamos en tu estrategia','chatgpt-ads'=>'Qué trabajamos en ChatGPT Ads','meta-ads'=>'Qué trabajamos en publicidad en Instagram y Meta','seo'=>'Qué trabajamos en posicionamiento SEO','sem'=>'Qué trabajamos en tus campañas SEM'];
 $details[$slug]=['heading'=>$headings[$slug]??'Qué trabajamos en '.mb_strtolower($services[$slug][0]),'intro'=>'Acordamos contigo las acciones y los entregables antes de empezar.','items'=>$items,'faqs'=>$faqs];
}
$details['pantalla-led']['heading'] = 'Packs de publicidad previstos para Raos';
$details['pantalla-led']['intro'] = 'Dinos qué modalidad te interesa. Confirmaremos tarifas, calendario y condiciones de emisión cuando la pantalla esté disponible.';
$details['pantalla-led']['formats'] = [
 'heading' => 'Anuncios para negocios y mensajes para ocasiones especiales',
 'intro' => 'Indícanos si tienes una pieza preparada, si necesitas ayuda con el diseño o si quieres consultar por un mensaje puntual.',
 'items' => [
  ['title' => 'Emisión de tu anuncio', 'text' => 'Si ya tienes una imagen o un vídeo, revisaremos cómo adaptarlo al formato horizontal de la pantalla. Facilitaremos las especificaciones de entrega antes de preparar la pieza.'],
  ['title' => 'Diseño y adaptación', 'text' => 'Podemos preparar un anuncio a partir de tu logo, fotos y mensaje, con texto breve y legible desde la vía. El diseño se presupuesta aparte.'],
  ['title' => 'Mensajes para ocasiones especiales', 'text' => 'Recogemos interés para felicitaciones, bienvenidas y sorpresas. Cuéntanos qué quieres mostrar y cuándo te gustaría hacerlo.'],
 ],
];
return $details;
})();
