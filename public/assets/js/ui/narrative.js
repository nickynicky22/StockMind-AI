/**
 * Récit StockMind AI — animations légères au défilement.
 *
 * - Révèle les blocs `.reveal` à l'apparition (IntersectionObserver).
 * - Compte les grands chiffres une seule fois (`[data-countup]`).
 * - Anime les étapes des sections `.scrolly` (page de synthèse).
 *
 * Tout est désactivé proprement si l'utilisateur préfère réduire les
 * mouvements, et le contenu reste lisible sans JavaScript.
 */

const reduit = () => {
    try {
        return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    } catch {
        return false;
    }
};

const formatNombre = (valeur, decimales) => {
    const options = {
        minimumFractionDigits: decimales,
        maximumFractionDigits: decimales,
    };
    try {
        return new Intl.NumberFormat('fr-FR', options).format(valeur);
    } catch {
        return valeur.toFixed(decimales).replace('.', ',');
    }
};

/** Anime un compteur de 0 (ou data-depuis) jusqu'à data-countup. */
const compter = (el) => {
    if (el.dataset.compteurFait === '1') {
        return;
    }
    el.dataset.compteurFait = '1';

    const cible = Number(el.dataset.countup || '0');
    const depart = Number(el.dataset.depuis || '0');
    const decimales = Number(el.dataset.decimales || '0');
    const suffixe = el.dataset.suffixe || '';
    const prefixe = el.dataset.prefixe || '';
    if (!Number.isFinite(cible) || reduit()) {
        el.textContent = prefixe + formatNombre(cible, decimales) + suffixe;
        return;
    }

    const duree = Math.min(1600, Math.max(600, Number(el.dataset.duree || '1100')));
    const debut = performance.now();
    const ease = (t) => 1 - Math.pow(1 - t, 3);

    const etape = (maintenant) => {
        const t = Math.min(1, (maintenant - debut) / duree);
        const valeur = depart + (cible - depart) * ease(t);
        el.textContent = prefixe + formatNombre(valeur, decimales) + suffixe;
        if (t < 1) {
            window.requestAnimationFrame(etape);
        }
    };
    window.requestAnimationFrame(etape);
};

/** Révèle les blocs et lance les compteurs à l'apparition. */
export const initReveal = (racine = document) => {
    const blocs = Array.from(racine.querySelectorAll('.reveal'));
    const compteurs = Array.from(racine.querySelectorAll('[data-countup]'));

    if (!('IntersectionObserver' in window) || reduit()) {
        blocs.forEach((bloc) => bloc.classList.add('is-visible'));
        compteurs.forEach((el) => compter(el));
        return;
    }

    const observateur = new IntersectionObserver(
        (entrees) => {
            entrees.forEach((entree) => {
                if (!entree.isIntersecting) {
                    return;
                }
                entree.target.classList.add('is-visible');
                entree.target.querySelectorAll?.('[data-countup]').forEach(compter);
                if (entree.target.matches?.('[data-countup]')) {
                    compter(entree.target);
                }
                observateur.unobserve(entree.target);
            });
        },
        { threshold: 0.18, rootMargin: '0px 0px -40px 0px' }
    );

    blocs.forEach((bloc) => observateur.observe(bloc));
    compteurs.forEach((el) => {
        if (!el.closest('.reveal')) {
            observateur.observe(el);
        }
    });
};

/** Scrollytelling : l'étape visible pilote le panneau de la scène. */
export const initScrolly = (racine = document) => {
    const sections = Array.from(racine.querySelectorAll('[data-scrolly]'));
    if (sections.length === 0) {
        return;
    }

    sections.forEach((section) => {
        const etapes = Array.from(section.querySelectorAll('.scrolly__step'));
        const panneaux = Array.from(section.querySelectorAll('.scrolly__panel'));
        const scene = section.querySelector('.scrolly__stage');
        if (etapes.length === 0 || panneaux.length === 0) {
            return;
        }

        const activer = (index) => {
            etapes.forEach((etape, i) => {
                etape.classList.toggle('is-active', i === index);
                etape.setAttribute('aria-current', i === index ? 'step' : 'false');
            });
            panneaux.forEach((panneau, i) => {
                panneau.classList.toggle('is-active', i === index);
            });
            if (scene) {
                scene.classList.add('js-in');
                scene.dataset.etape = String(index);
            }
        };

        activer(0);

        if (!('IntersectionObserver' in window) || reduit()) {
            return;
        }

        const observateur = new IntersectionObserver(
            (entrees) => {
                entrees.forEach((entree) => {
                    if (!entree.isIntersecting) {
                        return;
                    }
                    const index = etapes.indexOf(entree.target);
                    if (index >= 0) {
                        activer(index);
                    }
                });
            },
            { rootMargin: '-45% 0px -45% 0px', threshold: 0 }
        );

        etapes.forEach((etape) => observateur.observe(etape));
    });
};

/** Point d'entrée commun. */
export const initNarrative = (racine = document) => {
    if (!racine.documentElement) {
        return;
    }
    racine.documentElement.classList.add('sm-js');
    initReveal(racine);
    initScrolly(racine);
};

if (typeof document !== 'undefined' && !document.documentElement.dataset.narrativeIgnore) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => initNarrative(document));
    } else {
        initNarrative(document);
    }
}
