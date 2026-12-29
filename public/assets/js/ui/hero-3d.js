/**
 * Scène 3D légère de l'accueil — étagère et cartons stylisés.
 *
 * Contraintes tenues :
 * - three.js est servi localement (`/assets/js/vendor/three.min.js`), aucun CDN.
 * - Une seule étagère, 8 cartons, pas de textures, pas de lumières coûteuses.
 * - Le rendu s'arrête hors écran et quand l'onglet est caché.
 * - Avec `prefers-reduced-motion`, une seule image fixe est dessinée.
 * - Sans WebGL ou sans three.js, l'illustration de repli en CSS reste visible.
 */

const COULEURS = [0x4f46e5, 0x0ea5e9, 0x7c3aed, 0x6366f1];

export const initHeroScene = () => {
    const canvas = document.querySelector('[data-hero-3d]');
    if (!canvas) {
        return;
    }
    const conteneur = canvas.closest('.story-hero__stage') || canvas.parentElement;
    const repli = () => {
        if (conteneur) {
            conteneur.classList.add('is-fallback');
        }
    };

    const THREE = window.THREE;
    if (!THREE) {
        repli();
        return;
    }

    let renderer;
    try {
        renderer = new THREE.WebGLRenderer({
            canvas,
            antialias: true,
            alpha: true,
            powerPreference: 'low-power',
        });
    } catch {
        repli();
        return;
    }

    let reduit = false;
    try {
        reduit = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    } catch {
        reduit = false;
    }

    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.75));
    renderer.setClearColor(0x000000, 0);

    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(34, 1, 0.1, 60);
    camera.position.set(4.6, 3.4, 6.4);
    camera.lookAt(0, 1.15, 0);

    scene.add(new THREE.AmbientLight(0xffffff, 0.72));
    const principale = new THREE.DirectionalLight(0xffffff, 0.9);
    principale.position.set(4, 6, 5);
    scene.add(principale);
    const cyan = new THREE.PointLight(0x38bdf8, 0.7, 18);
    cyan.position.set(-4, 2.4, 3);
    scene.add(cyan);

    const groupe = new THREE.Group();
    scene.add(groupe);

    // Deux planches d'étagère.
    const matierePlanche = new THREE.MeshStandardMaterial({
        color: 0xe8e4f7,
        roughness: 0.55,
        metalness: 0.15,
    });
    const hauteurs = [0.1, 1.55];
    hauteurs.forEach((y) => {
        const planche = new THREE.Mesh(new THREE.BoxGeometry(4.7, 0.1, 1.9), matierePlanche);
        planche.position.set(0, y, 0);
        groupe.add(planche);
    });

    // Montants fins à l'arrière.
    const matiereMontant = new THREE.MeshStandardMaterial({
        color: 0x9ea3d6,
        roughness: 0.5,
        metalness: 0.2,
        transparent: true,
        opacity: 0.75,
    });
    [-2.28, 2.28].forEach((x) => {
        const montant = new THREE.Mesh(new THREE.BoxGeometry(0.08, 3, 0.08), matiereMontant);
        montant.position.set(x, 1.5, -0.85);
        groupe.add(montant);
    });

    // Cartons : quelques boîtes de tailles différentes.
    const cartons = [];
    const disposition = [
        { x: -1.75, y: 0.1, h: 0.9, w: 0.85, c: 0 },
        { x: -0.8, y: 0.1, h: 0.68, w: 0.8, c: 1 },
        { x: 0.1, y: 0.1, h: 1.05, w: 0.82, c: 2 },
        { x: 1.05, y: 0.1, h: 0.74, w: 0.78, c: 0 },
        { x: 1.9, y: 0.1, h: 0.88, w: 0.62, c: 3 },
        { x: -1.55, y: 1.55, h: 0.72, w: 0.82, c: 2 },
        { x: -0.55, y: 1.55, h: 0.95, w: 0.78, c: 0 },
        { x: 0.45, y: 1.55, h: 0.62, w: 0.86, c: 1 },
        { x: 1.5, y: 1.55, h: 0.8, w: 0.7, c: 3 },
    ];
    disposition.forEach((c, index) => {
        const matiere = new THREE.MeshStandardMaterial({
            color: COULEURS[c.c],
            roughness: 0.42,
            metalness: 0.08,
        });
        const boite = new THREE.Mesh(new THREE.BoxGeometry(c.w, c.h, c.w * 0.82), matiere);
        boite.position.set(c.x, c.y + c.h / 2, 0.1);
        boite.rotation.y = (index % 2 === 0 ? 1 : -1) * 0.08;
        groupe.add(boite);
        cartons.push({ mesh: boite, baseY: boite.position.y, phase: index * 0.7 });
    });

    const redimensionner = () => {
        const largeur = Math.max(160, canvas.clientWidth || 280);
        const hauteur = Math.max(120, canvas.clientHeight || 220);
        renderer.setSize(largeur, hauteur, false);
        camera.aspect = largeur / hauteur;
        camera.updateProjectionMatrix();
    };
    redimensionner();

    let enVue = true;
    let ongletVisible = !document.hidden;
    let frame = 0;
    const horloge = new THREE.Clock();

    const dessiner = () => {
        const t = horloge.getElapsedTime();
        groupe.rotation.y = Math.sin(t * 0.22) * 0.12 + 0.08;
        cartons.forEach((carton) => {
            carton.mesh.position.y = carton.baseY + Math.sin(t * 0.9 + carton.phase) * 0.018;
        });
        renderer.render(scene, camera);
    };

    const boucle = () => {
        frame = 0;
        if (!enVue || !ongletVisible || reduit) {
            return;
        }
        dessiner();
        frame = window.requestAnimationFrame(boucle);
    };

    const demarrer = () => {
        if (reduit) {
            dessiner();
            return;
        }
        if (!frame && enVue && ongletVisible) {
            frame = window.requestAnimationFrame(boucle);
        }
    };

    if ('ResizeObserver' in window) {
        const observateurTaille = new ResizeObserver(() => {
            redimensionner();
            if (reduit) {
                dessiner();
            }
        });
        observateurTaille.observe(canvas);
    } else {
        window.addEventListener('resize', redimensionner);
    }

    if ('IntersectionObserver' in window) {
        const observateurVue = new IntersectionObserver(
            (entrees) => {
                entrees.forEach((entree) => {
                    enVue = entree.isIntersecting;
                    if (enVue) {
                        demarrer();
                    }
                });
            },
            { threshold: 0.05 }
        );
        observateurVue.observe(canvas);
    }

    document.addEventListener('visibilitychange', () => {
        ongletVisible = !document.hidden;
        if (ongletVisible) {
            demarrer();
        }
    });

    canvas.addEventListener('webglcontextlost', (evenement) => {
        evenement.preventDefault();
        repli();
    });

    dessiner();
    demarrer();
};
