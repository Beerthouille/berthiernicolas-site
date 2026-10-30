// =====================================================================
// Offre de partenariat : source unique pour le site (section Partenariat)
// et le dossier (dossier.html). Modifier ici met à jour les deux.
//
// Chaque formule : name, price, items (badge et main pour la formule mise en avant).
// L'option inherit: true affiche la première ligne en gris (« Tout ce qu'inclut la formule… »).
// Les textes sont insérés en HTML : &nbsp; évite les retours à la ligne mal placés
// (« 4 700 », « ? », guillemets français).
// =====================================================================
window.NB_PARTNERSHIP = {
  fr: {
    whyLabel: "Pourquoi moi",
    why: [
      { h: "4 ans chez Luxair", p: "PNC de 2022 à 2026 : relation client, sécurité, image de marque. J'ai déjà représenté une compagnie aérienne auprès de milliers de passagers." },
      { h: "Un engagement prouvé", p: "Je finance seul l'intégralité de ma formation. Ce n'est pas un projet sur le papier : il avance, examen après examen." },
      { h: "Une progression vérifiable", p: "Examens, heures de vol, calendrier : tout est public et à jour sur mon site. Vous savez exactement ce que vous soutenez." },
      { h: "Une communauté déjà active", p: "4&nbsp;700 abonnés sur Instagram et les mêmes contenus sur TikTok, dans l'aviation : une niche où l'engagement est particulièrement fort." },
      { h: "Du contenu pour vous", p: "Des photos et vidéos en vol avec votre marque, libres de droits pour vos propres réseaux." },
      { h: "Une vitrine au quotidien", p: "À Burgos jusqu'en mai 2027, je côtoie chaque jour plus de 200 élèves pilotes : à l'aéroport, en cours, à la résidence. Votre logo sur mon matériel est vu par de futurs pilotes de ligne. Une démarche inédite à l'école." }
    ],
    plansLabel: "Les formules",
    plans: [
      { name: "Soutien", price: "500&nbsp;€", items: [
        "Votre logo et un lien sur mon site et dans mon dossier",
        "Une annonce du partenariat sur Instagram et TikTok",
        "Un rapport de visibilité en fin de formation"
      ] },
      { name: "Partenaire", price: "2&nbsp;500&nbsp;€", inherit: true, items: [
        "Tout ce qu'inclut la formule Soutien",
        "Votre logo en sticker sur mon matériel de vol, visible dans tous mes contenus et chaque jour à l'école",
        "4 publications et 12 stories mentionnant votre marque, sur Instagram et TikTok",
        "10 photos professionnelles avec votre marque, libres de droits",
        "Un rapport de visibilité trimestriel"
      ] },
      { name: "Partenaire principal", badge: "Une seule place", main: true, price: "8&nbsp;000 – 10&nbsp;000&nbsp;€", inherit: true, items: [
        "Tout ce qu'inclut la formule Partenaire",
        "Votre logo en première position partout : site, dossier, matériel",
        "Une publication par mois et une annonce dédiée, sur Instagram et TikTok",
        "25 photos et une vidéo avec votre marque, libres de droits",
        "Une intervention dans votre entreprise : «&nbsp;De la cabine au cockpit&nbsp;»",
        "L'exclusivité dans votre secteur",
        "Un rapport de visibilité mensuel"
      ] }
    ],
    plansNote: "Une facture est émise pour chaque contribution financière.",
    kindLabel: "Partenaire matériel",
    kindTitle: "Votre produit, à bord de chaque vol.",
    kindText: "Un produit ou un service utile à ma formation : je l'utilise en conditions réelles, je le montre dans mes contenus, et vous bénéficiez de contreparties à la hauteur de sa valeur.",
    kindExamples: ["Casque", "Tablette et support", "Sacoche de vol", "Logiciels et abonnements", "Heures de simulateur"],
    kindItems: [
      "Une story de déballage avec #produitoffert et votre compte identifié",
      "Votre produit utilisé et montré en vol, en conditions réelles",
      "Votre produit vu chaque jour par plus de 200 élèves pilotes de l'école",
      "Un retour d'expérience honnête après quelques semaines d'utilisation",
      "Votre logo et un lien sur mon site, parmi mes partenaires"
    ],
    kindExample: "Comme Skyden, qui m'a offert un an d'abonnement à son carnet de vol numérique.",
    measureLabel: "Des résultats mesurables",
    measureText: "Vous recevez un rapport de visibilité : portée des publications, vues des stories, clics depuis mon site vers le vôtre. Mes statistiques Instagram et TikTok vous sont accessibles en toute transparence.",
    langNote: ""
  },

  en: {
    whyLabel: "Why me",
    why: [
      { h: "4 years at Luxair", p: "Cabin crew from 2022 to 2026: customer care, safety, brand image. I've already represented an airline to thousands of passengers." },
      { h: "Proven commitment", p: "I'm funding my entire training myself. This isn't just an idea on paper: it's moving forward, exam after exam." },
      { h: "Verifiable progress", p: "Exams, flight hours, timeline: everything is public and up to date on my website. You know exactly what you're backing." },
      { h: "An engaged audience", p: "4,700 followers on Instagram and the same content on TikTok, in aviation: a niche known for particularly strong engagement." },
      { h: "Content you can use", p: "In-flight photos and videos featuring your brand, royalty-free for your own channels." },
      { h: "Seen every day", p: "In Burgos until May 2027, I spend every day alongside more than 200 student pilots: at the airport, in class and at the residence. Your logo on my gear is seen by future airline pilots. No student at the school has done this before." }
    ],
    plansLabel: "Packages",
    plans: [
      { name: "Supporter", price: "€500", items: [
        "Your logo and a link on my website and in my proposal",
        "A partnership announcement on Instagram and TikTok",
        "A visibility report at the end of my training"
      ] },
      { name: "Partner", price: "€2,500", inherit: true, items: [
        "Everything in Supporter",
        "Your logo as a sticker on my flight gear, visible in all my content and every day at school",
        "4 posts and 12 stories mentioning your brand, on Instagram and TikTok",
        "10 professional photos featuring your brand, royalty-free",
        "A quarterly visibility report"
      ] },
      { name: "Main partner", badge: "One spot only", main: true, price: "€8,000–10,000", inherit: true, items: [
        "Everything in Partner",
        "Top logo placement everywhere: website, proposal, gear",
        "A monthly post and a dedicated announcement, on Instagram and TikTok",
        "25 photos and a video featuring your brand, royalty-free",
        "A talk at your company: “From the cabin to the cockpit”",
        "Exclusivity in your sector",
        "A monthly visibility report"
      ] }
    ],
    plansNote: "An invoice is issued for every financial contribution.",
    kindLabel: "In-kind partner",
    kindTitle: "Your product, on board every flight.",
    kindText: "A product or service that's useful for my training: I use it in real conditions, feature it in my content, and you get benefits in line with its value.",
    kindExamples: ["Headset", "Tablet and kneeboard", "Flight bag", "Software and subscriptions", "Simulator time"],
    kindItems: [
      "An unboxing story with #gifted and your account tagged",
      "Your product used and featured in flight, in real-world conditions",
      "Your product seen every day by more than 200 student pilots at my school",
      "An honest review after a few weeks of use",
      "Your logo and a link on my website, listed among my partners"
    ],
    kindExample: "Like Skyden, who gave me a one-year subscription to their digital pilot logbook.",
    measureLabel: "How we measure it",
    measureText: "You'll receive a visibility report: post reach, story views and clicks from my website to yours. My Instagram and TikTok statistics are fully open to you.",
    langNote: ""
  },

  es: {
    whyLabel: "Por qué yo",
    why: [
      { h: "4 años en Luxair", p: "Tripulante de cabina de 2022 a 2026: atención al cliente, seguridad, imagen de marca. Ya he representado a una aerolínea ante miles de pasajeros." },
      { h: "Un compromiso demostrado", p: "Costeo toda la formación de mi propio bolsillo. No es un proyecto sobre el papel: avanza, examen tras examen." },
      { h: "Un progreso verificable", p: "Exámenes, horas de vuelo, calendario: todo es público y está actualizado en mi web. Sabrá exactamente qué está apoyando." },
      { h: "Una comunidad ya activa", p: "4.700 seguidores en Instagram y el mismo contenido en TikTok, en el mundo de la aviación: un nicho con un nivel de interacción especialmente alto." },
      { h: "Contenido para usted", p: "Fotos y vídeos en vuelo con su marca, libres de derechos para sus propias redes." },
      { h: "Un escaparate diario", p: "En Burgos hasta mayo de 2027, convivo a diario con más de 200 alumnos piloto: en el aeropuerto, en clase y en la residencia. Su logotipo en mi material lo ven futuros pilotos de línea. Ningún alumno de la escuela lo había propuesto antes." }
    ],
    plansLabel: "Modalidades",
    plans: [
      { name: "Apoyo", price: "500&nbsp;€", items: [
        "Su logotipo y un enlace en mi web y en mi dossier",
        "Un anuncio de la colaboración en Instagram y TikTok",
        "Un informe de visibilidad al final de la formación"
      ] },
      { name: "Colaborador", price: "2.500&nbsp;€", inherit: true, items: [
        "Todo lo incluido en Apoyo",
        "Su logotipo en una pegatina sobre mi material de vuelo, visible en todo mi contenido y a diario en la escuela",
        "4 publicaciones y 12 stories que mencionan su marca, en Instagram y TikTok",
        "10 fotos profesionales con su marca, libres de derechos",
        "Un informe de visibilidad trimestral"
      ] },
      { name: "Colaborador principal", badge: "Plaza única", main: true, price: "8.000 – 10.000&nbsp;€", inherit: true, items: [
        "Todo lo incluido en Colaborador",
        "Su logotipo en lugar preferente en todos los soportes: web, dossier y material",
        "Una publicación al mes y un anuncio exclusivo, en Instagram y TikTok",
        "25 fotos y un vídeo con su marca, libres de derechos",
        "Una charla en su empresa: «De la cabina de pasajeros a los mandos»",
        "Exclusividad en su sector",
        "Un informe de visibilidad mensual"
      ] }
    ],
    plansNote: "Se emite factura por cada aportación económica.",
    kindLabel: "Colaboración en especie",
    kindTitle: "Su producto, a bordo en cada vuelo.",
    kindText: "Un producto o servicio útil para mi formación: lo utilizo en condiciones reales, lo muestro en mi contenido y usted obtiene contrapartidas acordes a su valor.",
    kindExamples: ["Cascos de aviación", "Tableta y soporte", "Bolsa de vuelo", "Software y suscripciones", "Horas de simulador"],
    kindItems: [
      "Una story de unboxing con #regalo y su cuenta etiquetada",
      "Su producto utilizado y mostrado en vuelo, en condiciones reales",
      "Su producto a la vista de más de 200 alumnos piloto cada día en la escuela",
      "Una opinión sincera tras unas semanas de uso",
      "Su logotipo y un enlace en mi web, entre mis colaboradores"
    ],
    kindExample: "Como Skyden, que me ha regalado un año de suscripción a su libro de vuelo digital.",
    measureLabel: "Cómo lo medimos",
    measureText: "Recibirá un informe de visibilidad: alcance de las publicaciones, visualizaciones de las stories y clics desde mi web hacia la suya. Mis estadísticas de Instagram y TikTok están a su disposición con total transparencia.",
    langNote: "Mi español aún está mejorando: si le resulta cómodo, prefiero comunicarme en inglés o en francés."
  }
};

// Rendu commun : « Pourquoi moi » et cartes des formules (site et dossier)
window.NB_PARTNERSHIP_RENDER = {
  why(container, data) {
    container.innerHTML = data.why.map(w => `<div class="why-item"><h3>${w.h}</h3><p>${w.p}</p></div>`).join('');
  },
  plans(container, data) {
    container.innerHTML = data.plans.map(p => `
      <article class="plan${p.main ? ' main' : ''}">
        <div class="plan-top"><h3>${p.name}</h3>${p.badge ? `<span class="plan-badge">${p.badge}</span>` : ''}</div>
        <p class="plan-price">${p.price}</p>
        <ul>${p.items.map((it, i) => `<li${p.inherit && i === 0 ? ' class="inherit"' : ''}>${it}</li>`).join('')}</ul>
      </article>`).join('');
  },
  // Encadré « Partenaire matériel » (dons en nature)
  kind(container, d) {
    container.innerHTML = `
      <div class="kind-main">
        <p class="label kind-label">${d.kindLabel}</p>
        <h3>${d.kindTitle}</h3>
        <p>${d.kindText}</p>
        <ul class="kind-tags">${d.kindExamples.map(x => `<li>${x}</li>`).join('')}</ul>
      </div>
      <div class="kind-side">
        <ul class="kind-list">${d.kindItems.map(x => `<li>${x}</li>`).join('')}</ul>
        <p class="kind-example">${d.kindExample}</p>
      </div>`;
  }
};
