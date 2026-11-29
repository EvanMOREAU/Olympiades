/* Scénarios des vidéos de règles : une scène = sous-titre (sub), phrase lue à voix haute (voix) et éléments animés.
 * Modifier un texte ici puis relancer build.py régénère la vidéo, la voix et le fichier JSON lu par l'application. */
const RA = '#ff6b6b', RB = '#4dabf7', OR = '#fbbf24', VERT = '#10b981', VIOLET = '#c4b5fd';
const equipeA = (x, y, at = 0, extra = {}) => ({ k: 'card', t: 'Équipe A', bg: RA, x, y, w: 330, h: 170, at, ...extra });
const equipeB = (x, y, at = 0, extra = {}) => ({ k: 'card', t: 'Équipe B', bg: RB, x, y, w: 330, h: 170, at, ...extra });
const E = (t, x, y, at = 0, extra = {}) => ({ k: 'emoji', t, x, y, at, ...extra });
const T = (t, x, y, at = 0, extra = {}) => ({ k: 'text', t, x, y, at, ...extra });
const point = (x, y, at, extra = {}) => T('+1 point', x, y, at, { s: 64, c: OR, w: '800', mv: [at, at + 1, x, y - 40], ...extra });

const JEUX = {
    jokes_of_tonton: {
        titre: 'Les blagues de tonton', emoji: '🤡',
        scenes: [
            { label: '1 · Face à face', dur: 8, sub: 'Deux équipes, un joueur contre un joueur.',
              voix: 'Deux équipes, face à face : un joueur contre un joueur.',
              items: [equipeA(290, 330, 0.3, { e: '🙂' }), equipeB(990, 330, 0.8, { e: '🙂' }), T('VS', 640, 330, 1.6, { s: 90, c: OR, w: '800' }), E('🤡', 640, 190, 2.4, { s: 90, fx: 'bob' })] },
            { label: '2 · La blague', dur: 9, sub: 'Un joueur lit sa blague, l\'autre garde son sérieux !',
              voix: 'À tour de rôle, un joueur lit sa blague à l\'adversaire d\'en face. L\'adversaire doit garder son sérieux !',
              items: [E('🙋', 280, 360, 0.2, { s: 130 }), T('« Toc toc ? Qui est là ? »', 470, 250, 1.2, { s: 40, c: '#fff' }), E('🃏', 280, 220, 0.6, { s: 70 }), E('😐', 1000, 360, 0.6, { s: 150, fx: 'bob' }), T('Il garde son sérieux…', 1000, 490, 4, { s: 34, c: VIOLET, w: '600' })] },
            { label: '3 · Il rigole !', dur: 8, sub: 'S\'il rigole, il est éliminé !',
              voix: 'S\'il rigole, il est éliminé.',
              items: [E('😐', 640, 320, 0, { s: 170, out: 1.8 }), E('😂', 640, 320, 2, { s: 170, fx: 'shake' }), T('ÉLIMINÉ !', 640, 500, 3, { s: 84, c: '#ef4444', w: '800', fx: 'pulse' })] },
            { label: '4 · Le remplaçant', dur: 8, sub: 'Un coéquipier le remplace, l\'autre équipe marque 1 point.',
              voix: 'Un coéquipier prend sa place, et l\'autre équipe marque un point.',
              items: [equipeA(290, 300, 0, { e: '🙂' }), equipeB(990, 300, 0, { e: '😂' }), E('🙋', 990, 460, 1.2, { s: 70, mv: [1.2, 2.6, 990, 300] }), point(290, 470, 3.2)] },
            { label: '5 · La victoire', dur: 7, sub: 'Plus de joueur ? L\'autre équipe remporte l\'épreuve.',
              voix: 'Quand une équipe n\'a plus de joueur, l\'autre remporte l\'épreuve et les points d\'équipe.',
              items: [equipeA(640, 290, 0, { e: '🏆', w: 420, h: 230 }), T('Elle remporte l\'épreuve !', 640, 470, 1.2, { s: 46, c: OR, w: '800' }), { k: 'confetti', at: 1 }] },
        ],
    },

    gobelet_infernal: {
        titre: 'Le gobelet infernal', emoji: '🥤',
        scenes: [
            { label: '1 · Le matériel', dur: 7, sub: 'Chaque équipe a 10 gobelets.',
              voix: 'Chaque équipe dispose de dix gobelets.',
              items: [E('🥤', 330, 330, 0.3, { s: 110 }), E('🥤', 420, 330, 0.5, { s: 110 }), E('🥤', 510, 330, 0.7, { s: 110 }), E('🥤', 800, 330, 0.9, { s: 110 }), E('🥤', 890, 330, 1.1, { s: 110 }), E('🥤', 980, 330, 1.3, { s: 110 }), T('× 10', 640, 500, 2, { s: 80, c: OR, w: '800' })] },
            { label: '2 · La pyramide', dur: 9, sub: 'Les empiler en pyramide…',
              voix: 'Il faut les empiler en pyramide, puis les remettre en une seule pile, le plus vite possible.',
              items: [E('🥤', 560, 430, 0.3, { s: 100 }), E('🥤', 640, 430, 0.6, { s: 100 }), E('🥤', 720, 430, 0.9, { s: 100 }), E('🥤', 600, 340, 1.4, { s: 100 }), E('🥤', 680, 340, 1.7, { s: 100 }), E('🥤', 640, 250, 2.2, { s: 100 }), T('puis une seule pile !', 640, 540, 5, { s: 46, c: VIOLET })] },
            { label: '3 · Le relais', dur: 8, sub: 'Les joueurs passent l\'un après l\'autre.',
              voix: 'Les joueurs passent les uns après les autres, façon relais.',
              items: [E('🏃', 200, 380, 0, { s: 120, mv: [0.5, 3.5, 1080, 380] }), E('🥤', 200, 300, 0, { s: 70, mv: [0.5, 3.5, 1080, 300] }), E('🧍', 1100, 400, 0.2, { s: 100 }), T('Au suivant !', 640, 520, 4, { s: 56, c: OR, w: '800' })] },
            { label: '4 · Les points', dur: 8, sub: '1 point pour la première équipe, +1 si la pyramide ne tombe pas.',
              voix: 'Un point pour l\'équipe qui termine en premier. Et un point bonus si personne n\'a fait tomber la pyramide.',
              items: [equipeA(300, 300, 0, { e: '🏁' }), point(300, 470, 1.2), equipeB(980, 300, 0.3, { e: '🥤' }), T('+1 bonus si rien ne tombe', 980, 470, 3.5, { s: 36, c: VERT, w: '700' })] },
        ],
    },

    transfert_bonbons: {
        titre: 'Le transfert de bonbons', emoji: '🍬',
        scenes: [
            { label: '1 · Le matériel', dur: 8, sub: 'Deux bols, des bonbons, des baguettes.',
              voix: 'Il vous faut deux bols, des bonbons, et deux paires de baguettes chinoises.',
              items: [E('🥣', 330, 340, 0.2, { s: 130 }), E('🍬', 330, 250, 0.8, { s: 70 }), E('🍬', 380, 270, 1, { s: 60 }), E('🥣', 950, 340, 0.6, { s: 130 }), E('🥢', 640, 360, 1.6, { s: 120, fx: 'bob' })] },
            { label: '2 · 30 secondes', dur: 9, sub: '30 secondes pour transférer un maximum de bonbons.',
              voix: 'Chaque participant a trente secondes pour transférer un maximum de bonbons d\'un bol à l\'autre, uniquement avec les baguettes.',
              items: [E('🥣', 280, 400, 0), E('🥣', 1000, 400, 0), E('🍬', 280, 340, 0.5, { s: 70, mv: [1.5, 3.5, 1000, 340] }), E('🍬', 320, 340, 0, { s: 60, mv: [3, 5, 960, 340] }), { k: 'timer', x: 640, y: 210, from: 9, at: 0.5 }] },
            { label: '3 · Le compte', dur: 8, sub: 'Les bonbons de chaque joueur sont comptés.',
              voix: 'Les bonbons de chaque joueur sont comptés.',
              items: [equipeA(300, 300, 0, { e: '🍬' }), { k: 'counter', x: 300, y: 470, from: 0, to: 17, at: 1, dur: 2.5, s: 80, suf: ' 🍬' }, equipeB(980, 300, 0.3, { e: '🍬' }), { k: 'counter', x: 980, y: 470, from: 0, to: 12, at: 1, dur: 2.5, s: 80, suf: ' 🍬' }] },
            { label: '4 · La victoire', dur: 7, sub: 'Le plus de bonbons transférés l\'emporte.',
              voix: 'L\'équipe qui en a transféré le plus l\'emporte.',
              items: [equipeA(640, 300, 0, { e: '🏆', w: 420, h: 230 }), T('17 bonbons !', 640, 480, 1, { s: 56, c: OR, w: '800' }), { k: 'confetti', at: 1 }] },
        ],
    },

    souffle_champion: {
        titre: 'Le souffle du champion', emoji: '🏓',
        scenes: [
            { label: '1 · Le matériel', dur: 7, sub: 'Des balles de ping-pong et des gobelets.',
              voix: 'Il vous faut des balles de ping-pong, et des gobelets placés à quelques centimètres.',
              items: [E('🏓', 330, 340, 0.3, { s: 130 }), E('🥤', 900, 360, 0.8, { s: 130 }), T('quelques centimètres', 640, 500, 1.8, { s: 38, c: VIOLET, w: '600' })] },
            { label: '2 · On souffle !', dur: 9, sub: 'Souffle sur la balle pour la faire entrer. Pas de main !',
              voix: 'Chaque joueur doit faire avancer une balle en soufflant dessus, pour qu\'elle entre dans un gobelet. Pas de main !',
              items: [E('😮‍💨', 200, 360, 0.2, { s: 130 }), T('💨', 340, 370, 1, { s: 80, fx: 'bob' }), E('🏓', 420, 400, 0.2, { s: 70, mv: [1.5, 4.5, 860, 400] }), E('🥤', 940, 370, 0.4, { s: 130 }), E('🚫', 640, 220, 5, { s: 90, fx: 'pulse' }), T('Pas de main !', 640, 540, 5.2, { s: 46, c: '#ef4444', w: '800' })] },
            { label: '3 · 1 minute', dur: 8, sub: 'Le plus de tirs réussis en 1 minute gagne.',
              voix: 'L\'équipe qui réussit le plus de tirs en une minute gagne.',
              items: [{ k: 'timer', x: 640, y: 210, from: 60, at: 0.3, w: 320 }, equipeA(300, 400, 1, { e: '🏓', h: 150 }), { k: 'counter', x: 300, y: 530, from: 0, to: 6, at: 1.5, dur: 4, s: 60, suf: ' tirs' }, equipeB(980, 400, 1.3, { e: '🏓', h: 150 }), { k: 'counter', x: 980, y: 530, from: 0, to: 4, at: 1.5, dur: 4, s: 60, suf: ' tirs' }] },
        ],
    },

    relais_chaussettes: {
        titre: 'Le relais des chaussettes', emoji: '🧦',
        scenes: [
            { label: '1 · Le matériel', dur: 7, sub: 'Des chaussettes en boule et deux paniers.',
              voix: 'Il vous faut des chaussettes roulées en boule, et deux paniers placés à quelques mètres.',
              items: [E('🧦', 300, 340, 0.3, { s: 120 }), E('🧺', 960, 340, 0.8, { s: 140 }), T('quelques mètres', 640, 500, 1.6, { s: 38, c: VIOLET, w: '600' })] },
            { label: '2 · On lance !', dur: 9, sub: 'Lance 3 chaussettes dans le panier.',
              voix: 'Chaque participant lance trois chaussettes dans le panier, puis les récupère.',
              items: [E('🧍', 200, 400, 0, { s: 120 }), E('🧦', 300, 340, 0.8, { s: 60, mv: [1, 2.2, 940, 330] }), E('🧦', 300, 340, 2.6, { s: 60, mv: [2.6, 3.8, 940, 330] }), E('🧦', 300, 340, 4.2, { s: 60, mv: [4.2, 5.4, 940, 330] }), E('🧺', 960, 400, 0.3, { s: 140 }), T('× 3', 640, 520, 1, { s: 70, c: OR, w: '800' })] },
            { label: '3 · Le relais', dur: 8, sub: 'Reviens taper dans la main du suivant !',
              voix: 'Ensuite, il revient taper dans la main du suivant, et ainsi de suite.',
              items: [E('🏃', 900, 380, 0, { s: 120, mv: [0.4, 3, 360, 380], flip: true }), E('🧍', 280, 400, 0.2, { s: 120 }), E('🙏', 320, 270, 3.3, { s: 80, fx: 'pulse' }), T('Top là !', 640, 520, 3.5, { s: 56, c: OR, w: '800' })] },
            { label: '4 · Les points', dur: 7, sub: '1 point par chaussette dans le panier.',
              voix: 'L\'équipe qui marque le plus de paniers gagne. Un point par chaussette dans le panier.',
              items: [equipeA(300, 300, 0, { e: '🧺' }), { k: 'counter', x: 300, y: 470, from: 0, to: 9, at: 1, dur: 2.5, s: 80, suf: ' 🧦' }, equipeB(980, 300, 0.3, { e: '🧺' }), { k: 'counter', x: 980, y: 470, from: 0, to: 7, at: 1, dur: 2.5, s: 80, suf: ' 🧦' }] },
        ],
    },

    plateau_mystere: {
        titre: 'Le plateau mystère', emoji: '🧠',
        scenes: [
            { label: '1 · Le plateau', dur: 8, sub: 'Un plateau d\'une vingtaine d\'objets.',
              voix: 'Un plateau d\'une vingtaine d\'objets est présenté à une équipe.',
              items: [E('🔑', 420, 300, 0.4, { s: 80 }), E('🧸', 540, 340, 0.6, { s: 80 }), E('⏰', 660, 290, 0.8, { s: 80 }), E('🍎', 780, 340, 1, { s: 80 }), E('🎩', 860, 280, 1.2, { s: 80 }), E('📚', 480, 420, 1.4, { s: 80 }), E('🕶️', 640, 440, 1.6, { s: 80 }), E('🧴', 800, 440, 1.8, { s: 80 }), T('≈ 20 objets', 640, 180, 2.4, { s: 50, c: OR, w: '800' })] },
            { label: '2 · 30 secondes', dur: 8, sub: '30 secondes pour mémoriser, puis on cache !',
              voix: 'Elle a trente secondes pour les mémoriser, puis le plateau est caché.',
              items: [{ k: 'timer', x: 640, y: 230, from: 8, at: 0.3 }, E('🧠', 640, 420, 0.5, { s: 150, fx: 'pulse' }), E('🙈', 640, 420, 6, { s: 150 })] },
            { label: '3 · Silence !', dur: 8, sub: 'Sans communiquer : ni avant, ni après.',
              voix: 'L\'équipe doit se rappeler le plus d\'objets possible, sans communiquer : ni avant, ni après.',
              items: [E('🤐', 400, 340, 0.3, { s: 140 }), E('🤐', 640, 340, 0.6, { s: 140 }), E('🤐', 880, 340, 0.9, { s: 140 }), T('Aucune parole !', 640, 520, 2, { s: 56, c: '#ef4444', w: '800' })] },
            { label: '4 · Le compte', dur: 7, sub: 'Le plus d\'objets retrouvés l\'emporte.',
              voix: 'L\'équipe qui retrouve le plus d\'objets conformes remporte la manche.',
              items: [equipeA(300, 300, 0, { e: '🧠' }), { k: 'counter', x: 300, y: 470, from: 0, to: 14, at: 1, dur: 2.5, s: 80, suf: ' objets' }, equipeB(980, 300, 0.3, { e: '🧠' }), { k: 'counter', x: 980, y: 470, from: 0, to: 11, at: 1, dur: 2.5, s: 80, suf: ' objets' }] },
        ],
    },

    memoire_plateau: {
        titre: 'La mémoire du plateau', emoji: '🧩',
        scenes: [
            { label: '1 · La photo', dur: 8, sub: 'Un plateau garni d\'objets, on le prend en photo.',
              voix: 'Un plateau est garni d\'objets, disposés d\'une certaine manière. On en prend une photo.',
              items: [E('🍎', 520, 300, 0.3, { s: 80 }), E('🔑', 640, 360, 0.5, { s: 80 }), E('⏰', 760, 300, 0.7, { s: 80 }), E('📸', 1000, 250, 2, { s: 110, fx: 'pulse' })] },
            { label: '2 · On retire tout', dur: 8, sub: 'On retire tous les objets et on les pose à côté.',
              voix: 'Puis on retire tous les objets, et on les pose à côté.',
              items: [E('🍎', 520, 300, 0, { s: 80, mv: [1, 2.5, 300, 520] }), E('🔑', 640, 360, 0, { s: 80, mv: [1.3, 2.8, 420, 520] }), E('⏰', 760, 300, 0, { s: 80, mv: [1.6, 3.1, 540, 520] }), T('Plateau vide', 760, 330, 3.2, { s: 40, c: VIOLET, w: '600' })] },
            { label: '3 · On replace', dur: 8, sub: 'Chaque équipe replace les objets comme avant.',
              voix: 'Chaque équipe doit replacer les objets comme ils l\'étaient à l\'origine.',
              items: [E('🍎', 300, 520, 0.3, { s: 80, mv: [1, 2.5, 520, 300] }), E('🔑', 420, 520, 0.3, { s: 80, mv: [1.8, 3.3, 640, 360] }), E('⏰', 540, 520, 0.3, { s: 80, mv: [2.6, 4.1, 760, 300] }), E('🤔', 1000, 300, 0.5, { s: 120, fx: 'bob' })] },
            { label: '4 · Le verdict', dur: 7, sub: 'Le plateau le plus proche de la photo gagne.',
              voix: 'L\'équipe dont le plateau est le plus proche, avec le plus d\'objets bien placés, remporte la manche.',
              items: [equipeA(640, 290, 0, { e: '✅', w: 420, h: 230 }), T('Le plus d\'objets bien placés', 640, 470, 1, { s: 42, c: OR, w: '800' }), { k: 'confetti', at: 1 }] },
        ],
    },

    mot_interdit: {
        titre: 'Le mot interdit', emoji: '🚫',
        scenes: [
            { label: '1 · Une minute', dur: 8, sub: 'Fais deviner un maximum de mots en 1 minute.',
              voix: 'Chaque équipe doit faire deviner un maximum de mots à ses coéquipiers en une minute.',
              items: [{ k: 'timer', x: 640, y: 200, from: 60, at: 0.3, w: 320 }, E('🙋', 340, 400, 0.6, { s: 130 }), E('🤔', 640, 400, 0.9, { s: 110 }), E('🤔', 880, 400, 1.2, { s: 110 })] },
            { label: '2 · La carte', dur: 9, sub: 'Un mot à faire deviner, trois mots interdits.',
              voix: 'Pour chaque mot, trois mots sont interdits. Par exemple, faire deviner anniversaire sans dire gâteau, bougie ou cadeau.',
              items: [{ k: 'card', x: 640, y: 320, w: 620, h: 300, bg: '#fff', at: 0.3 }, T('ANNIVERSAIRE', 640, 240, 0.9, { s: 64, c: '#1e1b4b', w: '800' }), T('⛔ gâteau', 640, 330, 2, { s: 48, c: '#ef4444', w: '700' }), T('⛔ bougie', 640, 390, 3, { s: 48, c: '#ef4444', w: '700' }), T('⛔ cadeau', 640, 450, 4, { s: 48, c: '#ef4444', w: '700' })] },
            { label: '3 · Aïe !', dur: 8, sub: 'Mot interdit prononcé : on passe la carte.',
              voix: 'Un mot interdit prononcé ? La carte est passée.',
              items: [E('🙋', 300, 380, 0, { s: 130 }), T('« …un gâteau ! »', 560, 260, 0.8, { s: 40 }), E('🚨', 640, 400, 2, { s: 150, fx: 'pulse' }), T('Carte passée !', 640, 540, 2.3, { s: 56, c: '#ef4444', w: '800' })] },
            { label: '4 · Les points', dur: 7, sub: 'L\'équipe qui fait deviner le plus de mots gagne.',
              voix: 'L\'équipe qui fait deviner le plus de mots gagne.',
              items: [equipeA(300, 300, 0, { e: '🎯' }), { k: 'counter', x: 300, y: 470, from: 0, to: 8, at: 1, dur: 2.5, s: 80, suf: ' mots' }, equipeB(980, 300, 0.3, { e: '🎯' }), { k: 'counter', x: 980, y: 470, from: 0, to: 6, at: 1, dur: 2.5, s: 80, suf: ' mots' }] },
        ],
    },

    memoire_musicale: {
        titre: 'La mémoire musicale', emoji: '🎵',
        scenes: [
            { label: '1 · Dix extraits', dur: 8, sub: '10 extraits musicaux très courts.',
              voix: 'On vous fait écouter une succession de dix extraits musicaux très courts.',
              items: [E('🎧', 300, 330, 0.2, { s: 140 }), E('🎵', 500, 280, 0.8, { s: 80, fx: 'bob' }), E('🎶', 640, 360, 1.2, { s: 80, fx: 'bob' }), E('🎵', 780, 280, 1.6, { s: 80, fx: 'bob' }), T('× 10', 1000, 330, 2.4, { s: 100, c: OR, w: '800' })] },
            { label: '2 · Silence', dur: 8, sub: 'Pas de réponse après chaque extrait.',
              voix: 'Après chaque extrait, aucune réponse n\'est donnée. Il faut retenir les titres et les interprètes.',
              items: [E('🤫', 640, 300, 0.3, { s: 170 }), T('On retient… sans rien dire', 640, 480, 1.4, { s: 46, c: VIOLET, w: '700' })] },
            { label: '3 · À la fin', dur: 8, sub: 'Il faut tout restituer à la fin !',
              voix: 'Il faudra tout restituer à la fin : mémoire, concentration, et un peu de culture musicale !',
              items: [E('📝', 300, 330, 0.3, { s: 130 }), E('🎤', 640, 330, 0.9, { s: 130 }), E('🎼', 980, 330, 1.5, { s: 130 }), T('Titres et interprètes', 640, 500, 2.4, { s: 48, c: OR, w: '800' })] },
            { label: '4 · Les points', dur: 7, sub: '1 point par titre ou interprète trouvé.',
              voix: 'L\'équipe qui retrouve le plus de titres et d\'interprètes l\'emporte.',
              items: [equipeA(300, 300, 0, { e: '🎵' }), { k: 'counter', x: 300, y: 470, from: 0, to: 13, at: 1, dur: 2.5, s: 80 }, equipeB(980, 300, 0.3, { e: '🎵' }), { k: 'counter', x: 980, y: 470, from: 0, to: 9, at: 1, dur: 2.5, s: 80 }] },
        ],
    },

    momie_papier: {
        titre: 'Le challenge du papier toilette', emoji: '🧻',
        scenes: [
            { label: '1 · La momie', dur: 8, sub: 'Chaque équipe désigne une momie.',
              voix: 'Chaque équipe désigne un volontaire qui devient la momie.',
              items: [equipeA(290, 330, 0.3, { e: '🧍' }), equipeB(990, 330, 0.8, { e: '🧍' }), E('🧻', 640, 330, 1.6, { s: 120, fx: 'bob' })] },
            { label: '2 · On enroule', dur: 9, sub: 'L\'enrouler entièrement en 60 secondes.',
              voix: 'Les autres doivent l\'enrouler entièrement de papier toilette, en soixante secondes.',
              items: [{ k: 'timer', x: 640, y: 190, from: 60, at: 0.3, w: 320 }, E('🧍', 400, 430, 0.3, { s: 170 }), E('🧻', 400, 430, 2, { s: 170, rot: 0.2, fx: 'spin', fxFrom: 2 }), E('🧻', 900, 430, 2.6, { s: 120, fx: 'bob' }), E('🏃', 780, 430, 3, { s: 90, fx: 'bob' })] },
            { label: '3 · Le résultat', dur: 8, sub: 'La momie la plus réussie ou la plus drôle gagne.',
              voix: 'Le résultat le plus réussi et le plus drôle remporte le point.',
              items: [E('🧟', 640, 330, 0.3, { s: 180, fx: 'bob' }), point(640, 520, 2.4), { k: 'confetti', at: 2.4 }] },
        ],
    },

    dessin_aveugle: {
        titre: 'Le dessin à l\'aveugle', emoji: '🎨',
        scenes: [
            { label: '1 · Le dessinateur', dur: 8, sub: 'Un dessinateur aux yeux bandés, un sujet.',
              voix: 'Chaque équipe choisit un dessinateur qui aura les yeux bandés. On lui donne un sujet.',
              items: [E('🙈', 330, 330, 0.3, { s: 150 }), { k: 'card', x: 880, y: 330, w: 420, h: 200, bg: '#fff', at: 1.2 }, T('Sujet : un chat', 880, 330, 1.6, { s: 48, c: '#1e1b4b', w: '800' })] },
            { label: '2 · Il dessine', dur: 9, sub: 'Il dessine sans voir, ses coéquipiers devinent.',
              voix: 'Il dessine sans voir. Ses coéquipiers doivent deviner ce qu\'il représente.',
              items: [E('🙈', 280, 350, 0, { s: 140 }), E('✏️', 440, 350, 0.5, { s: 90, fx: 'shake' }), E('〰️', 800, 330, 1, { s: 110, rot: 0.3 }), E('🐱', 1000, 330, 3.5, { s: 120 }), E('🤔', 1000, 470, 1, { s: 90, fx: 'bob', out: 3.4 }), E('💡', 1000, 470, 3.6, { s: 90 })] },
            { label: '3 · Le vote', dur: 7, sub: 'Le dessin le plus reconnaissable gagne un point.',
              voix: 'Le dessin le plus reconnaissable rapporte un point.',
              items: [E('🖼️', 640, 300, 0.3, { s: 190 }), point(640, 500, 1.6), { k: 'confetti', at: 1.6 }] },
        ],
    },

    defi_mannequin: {
        titre: 'Le défi du mannequin', emoji: '📸',
        scenes: [
            { label: '1 · La situation', dur: 8, sub: 'L\'arbitre annonce une situation.',
              voix: 'Chaque équipe désigne trois participants. L\'arbitre annonce une situation.',
              items: [E('🧑‍⚖️', 280, 330, 0.3, { s: 150 }), { k: 'card', x: 860, y: 330, w: 560, h: 220, bg: '#fff', at: 1.2 }, T('3 personnes coincées', 860, 300, 1.6, { s: 40, c: '#1e1b4b', w: '800' }), T('dans un ascenseur', 860, 360, 1.8, { s: 40, c: '#1e1b4b', w: '800' })] },
            { label: '2 · 10 secondes', dur: 8, sub: 'Prenez la pose en moins de 10 secondes !',
              voix: 'Ils doivent prendre une pose collective en moins de dix secondes.',
              items: [{ k: 'timer', x: 640, y: 190, from: 7, at: 0.3 }, E('😱', 450, 400, 0.6, { s: 120 }), E('😰', 640, 400, 0.9, { s: 120 }), E('🥶', 830, 400, 1.2, { s: 120 }), E('📸', 640, 530, 5.5, { s: 90, fx: 'pulse' })] },
            { label: '3 · Le vote', dur: 8, sub: 'Le public vote pour la meilleure mise en scène.',
              voix: 'Le public vote pour la meilleure mise en scène.',
              items: [E('👏', 330, 340, 0.3, { s: 120, fx: 'bob' }), E('👏', 640, 340, 0.6, { s: 120, fx: 'bob' }), E('👏', 950, 340, 0.9, { s: 120, fx: 'bob' }), point(640, 520, 3)] },
        ],
    },

    vendeur_impossible: {
        titre: 'Le vendeur de l\'impossible', emoji: '📣',
        scenes: [
            { label: '1 · L\'objet', dur: 8, sub: 'Un objet totalement banal.',
              voix: 'Un objet totalement banal est donné à un participant.',
              items: [E('🙋', 330, 340, 0.3, { s: 150 }), E('🥄', 760, 340, 1, { s: 140, fx: 'bob' }), T('une cuillère…', 760, 490, 1.6, { s: 40, c: VIOLET, w: '600' })] },
            { label: '2 · La vente', dur: 9, sub: 'Vends-le comme une invention du siècle, en 45 secondes !',
              voix: 'Il doit le vendre comme s\'il s\'agissait d\'un produit révolutionnaire, en quarante-cinq secondes, pour convaincre le jury.',
              items: [{ k: 'timer', x: 640, y: 190, from: 45, at: 0.3, w: 320 }, E('📣', 300, 400, 0.5, { s: 130 }), E('🥄', 540, 400, 0.8, { s: 110 }), E('✨', 540, 320, 1.2, { s: 70, fx: 'spin' }), T('RÉVOLUTIONNAIRE !', 900, 400, 2, { s: 52, c: OR, w: '800', fx: 'pulse' })] },
            { label: '3 · Le jury', dur: 8, sub: 'Le plus convaincant, drôle ou extravagant gagne.',
              voix: 'Le plus convaincant, le plus drôle ou le plus extravagant remporte le point.',
              items: [E('🧑‍⚖️', 400, 330, 0.3, { s: 130 }), E('🧑‍⚖️', 640, 330, 0.6, { s: 130 }), E('🧑‍⚖️', 880, 330, 0.9, { s: 130 }), point(640, 520, 2.4), { k: 'confetti', at: 2.4 }] },
        ],
    },

    doublage_express: {
        titre: 'Le doublage express', emoji: '🎬',
        scenes: [
            { label: '1 · Scène muette', dur: 8, sub: 'Une scène de pub ou de film, sans le son.',
              voix: 'Des scènes de pub ou de films, sans le son, sont proposées.',
              items: [E('🎞️', 640, 320, 0.3, { s: 190 }), E('🔇', 640, 500, 1.2, { s: 90 })] },
            { label: '2 · On double', dur: 9, sub: 'Enregistre ta bande-son avec ton téléphone.',
              voix: 'Chaque joueur enregistre une bande-son par-dessus l\'extrait, avec son téléphone.',
              items: [E('🎞️', 320, 330, 0.3, { s: 150 }), E('📱', 640, 330, 0.8, { s: 140, fx: 'pulse' }), E('🙋', 960, 330, 1.4, { s: 140 }), E('🔴', 640, 200, 2, { s: 50, fx: 'pulse' })] },
            { label: '3 · La diffusion', dur: 8, sub: 'Les deux vidéos doublées passent sur l\'écran.',
              voix: 'Quand les deux équipes ont terminé, les deux vidéos doublées passent sur l\'écran.',
              items: [equipeA(300, 330, 0.3, { e: '📺' }), equipeB(980, 330, 1, { e: '📺' })] },
            { label: '4 · Le vote', dur: 8, sub: 'Tout le monde vote pour la meilleure prestation !',
              voix: 'Tout le monde vote pour la meilleure prestation.',
              items: [E('👏', 330, 330, 0.3, { s: 120, fx: 'bob' }), E('🗳️', 640, 330, 0.8, { s: 140 }), E('👏', 950, 330, 1.3, { s: 120, fx: 'bob' }), point(640, 520, 3), { k: 'confetti', at: 3 }] },
        ],
    },

    bluff_anecdotes: {
        titre: 'Le bluff des 3 anecdotes', emoji: '🤥',
        scenes: [
            { label: '1 · Trois anecdotes', dur: 9, sub: '2 anecdotes vraies, 1 inventée.',
              voix: 'Chaque équipe désigne un participant. Il raconte trois anecdotes : deux vraies et une inventée.',
              items: [E('🙋', 240, 340, 0.2, { s: 130 }), { k: 'card', x: 520, y: 340, w: 220, h: 200, bg: VERT, at: 1, e: '✅', t: 'Vraie' }, { k: 'card', x: 760, y: 340, w: 220, h: 200, bg: VERT, at: 1.8, e: '✅', t: 'Vraie' }, { k: 'card', x: 1000, y: 340, w: 220, h: 200, bg: '#ef4444', at: 2.6, e: '🤥', t: 'Inventée' }] },
            { label: '2 · Le mensonge', dur: 8, sub: 'L\'équipe adverse doit démasquer le mensonge.',
              voix: 'L\'équipe adverse doit identifier le mensonge.',
              items: [E('🤔', 330, 330, 0.3, { s: 150, fx: 'bob' }), E('🔍', 640, 330, 1, { s: 130, fx: 'pulse' }), E('🤥', 950, 330, 2, { s: 150 }), T('C\'est celle-là !', 950, 480, 3, { s: 44, c: OR, w: '800' })] },
            { label: '3 · Les points', dur: 8, sub: '1 point si le mensonge est démasqué… ou s\'il trompe tout le monde.',
              voix: 'Un point à l\'équipe qui démasque le mensonge, ou à celui qui a réussi à tromper tout le monde.',
              items: [equipeA(300, 300, 0, { e: '🕵️' }), point(300, 470, 1.2), equipeB(980, 300, 0.3, { e: '🎭' }), T('…ou bluff réussi !', 980, 470, 3, { s: 40, c: VIOLET, w: '700' })] },
        ],
    },

    calcul_impossible: {
        titre: 'Le calcul impossible', emoji: '🧮',
        scenes: [
            { label: '1 · L\'arbitre annonce', dur: 9, sub: 'L\'arbitre annonce un nombre cible et quelques chiffres.',
              voix: 'L\'arbitre annonce un nombre cible, et quelques chiffres.',
              items: [E('🧑‍⚖️', 220, 300, 0.2, { s: 170 }), T('L\'arbitre', 220, 420, 0.4, { s: 34 }), T('CIBLE', 760, 190, 1.2, { s: 30, c: VIOLET }),
                      { k: 'card', x: 760, y: 280, w: 300, h: 150, bg: OR, t: '100', ts: 110, c: '#1e1b4b', at: 1.2 }, T('CHIFFRES', 760, 410, 3, { s: 30, c: VIOLET }),
                      { k: 'tile', t: '2', x: 520, y: 500, s: 100, at: 3.4 }, { k: 'tile', t: '5', x: 635, y: 500, s: 100, at: 4 }, { k: 'tile', t: '10', x: 750, y: 500, s: 100, at: 4.6 },
                      { k: 'tile', t: '20', x: 865, y: 500, s: 100, at: 5.2 }, { k: 'tile', t: '50', x: 980, y: 500, s: 100, at: 5.8 }] },
            { label: '2 · Les équipes cherchent', dur: 8, sub: 'Chaque équipe cherche une opération qui donne le résultat.',
              voix: 'Chaque équipe doit trouver une opération, avec ces chiffres, qui donne exactement le nombre cible.',
              items: [{ k: 'tile', t: '100', x: 150, y: 190, s: 130, bg: OR, c: '#1e1b4b', at: 0 }, { k: 'tile', t: '2', x: 340, y: 190, s: 84, at: 0 }, { k: 'tile', t: '5', x: 440, y: 190, s: 84, at: 0 }, { k: 'tile', t: '10', x: 540, y: 190, s: 84, at: 0 }, { k: 'tile', t: '20', x: 640, y: 190, s: 84, at: 0 }, { k: 'tile', t: '50', x: 740, y: 190, s: 84, at: 0 },
                      equipeA(340, 430, 0.4, { e: '🤔' }), equipeB(940, 430, 0.7, { e: '🤔' }), T('...', 340, 305, 2, { s: 60, fx: 'bob' }), T('...', 940, 305, 2.2, { s: 60, fx: 'bob' })] },
            { label: '3 · Une équipe trouve !', dur: 9, sub: 'La première équipe à donner une bonne opération…',
              voix: 'La première équipe qui donne une bonne opération…',
              items: [{ k: 'tile', t: '100', x: 150, y: 190, s: 130, bg: OR, c: '#1e1b4b', at: 0 }, { k: 'tile', t: '2', x: 340, y: 190, s: 84, at: 0 }, { k: 'tile', t: '5', x: 440, y: 190, s: 84, bg: 'rgba(16,185,129,.35)', at: 0 }, { k: 'tile', t: '10', x: 540, y: 190, s: 84, bg: 'rgba(16,185,129,.35)', at: 0 }, { k: 'tile', t: '20', x: 640, y: 190, s: 84, bg: 'rgba(16,185,129,.35)', at: 0 }, { k: 'tile', t: '50', x: 740, y: 190, s: 84, at: 0 },
                      equipeA(220, 430, 0.3, { e: '🙋', w: 330, h: 190 }),
                      { k: 'tile', t: '50', x: 560, y: 430, s: 96, bg: '#fff', c: '#1e1b4b', at: 2 }, T('×', 680, 430, 2.7, { s: 90 }), { k: 'tile', t: '2', x: 800, y: 430, s: 96, bg: '#fff', c: '#1e1b4b', at: 3.4 }, T('=', 920, 430, 4.1, { s: 90 }), { k: 'tile', t: '100', x: 1040, y: 430, s: 96, bg: OR, c: '#1e1b4b', at: 4.8 },
                      T('✅ Bonne opération !', 800, 560, 6, { s: 44, c: '#86efac' })] },
            { label: '4 · Le point', dur: 7, sub: '…marque le point !',
              voix: '…marque le point !',
              items: [equipeA(640, 300, 0.2, { e: '🏆', w: 460, h: 260 }), T('+1 point', 640, 520, 1.4, { s: 70, c: OR, w: '800' }), { k: 'confetti', at: 1 }] },
        ],
    },
};
