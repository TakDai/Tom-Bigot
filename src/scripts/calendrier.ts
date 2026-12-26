/* Ce que la page publique et la page de gestion de l'agenda partagent. */
export const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
export const JOURS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
export type Etat = 'option' | 'pris';

export const cle = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
export const versDate = (c: string) => { const [a, m, j] = c.split('-').map(Number); return new Date(a, m - 1, j); };

/** « 12, 13 et 14 janvier 2027 » */
export function enClair(dates: string[]) {
  const groupes = new Map<string, string[]>();
  for (const c of [...dates].sort()) {
    const d = versDate(c), g = `${MOIS[d.getMonth()]} ${d.getFullYear()}`;
    groupes.set(g, [...(groupes.get(g) ?? []), d.getDate() === 1 ? '1er' : String(d.getDate())]);
  }
  return [...groupes].map(([g, l]) => `${l.length > 1 ? `${l.slice(0, -1).join(', ')} et ` : ''}${l.at(-1)} ${g}`).join(' ; ');
}

export async function demander<T>(corps?: Record<string, unknown>): Promise<T> {
  const r = await fetch('/agenda/api.php', corps
    ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Agenda': '1' }, body: JSON.stringify(corps) }
    : { cache: 'no-store' });
  let j: { erreur?: string };
  try { j = await r.json(); } catch { throw new Error('Le calendrier ne répond pas.'); }
  if (!r.ok) throw Object.assign(new Error(j.erreur ?? 'Le calendrier ne répond pas.'), { code: r.status });
  return j as T;
}

/** Calendrier de plusieurs mois. `regler` habille chaque jour ; `choix` reçoit les jours choisis après chaque geste. */
export function calendrier(boite: HTMLElement, options: { mois: () => number; regler: (b: HTMLButtonElement, jour: string) => void; choix: (jours: Set<string>) => void }) {
  const auj = new Date(), aujourdhui = cle(auj);
  let decalage = 0;
  const choisis = new Set<string>();
  let geste: { ajoute: boolean } | null = null, dernier = '';

  const marquer = () => { boite.querySelectorAll<HTMLButtonElement>('button[data-jour]').forEach((b) => b.setAttribute('aria-pressed', String(choisis.has(b.dataset.jour!)))); options.choix(choisis); };
  const mettre = (jour: string, ajoute: boolean) => { if (ajoute) choisis.add(jour); else choisis.delete(jour); };

  function dessiner() {
    const n = options.mois();
    boite.replaceChildren(...Array.from({ length: n }, (_, k) => {
      const p = new Date(auj.getFullYear(), auj.getMonth() + decalage + k, 1), a = p.getFullYear(), m = p.getMonth();
      const bloc = document.createElement('section');
      bloc.className = 'mois';
      bloc.innerHTML = `<h2>${MOIS[m]} <span>${a}</span></h2><div class="semaine" aria-hidden="true">${JOURS.map((j) => `<span>${j.slice(0, 2)}</span>`).join('')}</div>`;
      const grille = document.createElement('div');
      grille.className = 'jours';
      const nb = new Date(a, m + 1, 0).getDate();
      for (let j = 1; j <= nb; j++) {
        const d = new Date(a, m, j), c = cle(d), b = document.createElement('button');
        b.type = 'button'; b.dataset.jour = c; b.textContent = String(j);
        if (j === 1) b.style.gridColumnStart = String((d.getDay() + 6) % 7 + 1);
        const nom = `${JOURS[(d.getDay() + 6) % 7]} ${j === 1 ? '1er' : j} ${MOIS[m]}`;
        b.dataset.nom = nom; b.setAttribute('aria-label', nom); b.setAttribute('aria-pressed', String(choisis.has(c)));
        if (c < aujourdhui) { b.disabled = true; b.classList.add('passe'); } else options.regler(b, c);
        if (c === aujourdhui) b.classList.add('auj');
        grille.append(b);
      }
      bloc.append(grille);
      return bloc;
    }));
  }

  // Un clic choisit un jour ; à la souris, on glisse pour en prendre plusieurs, Maj + clic prend tout l'intervalle.
  boite.addEventListener('pointerdown', (e) => {
    const b = (e.target as HTMLElement).closest<HTMLButtonElement>('button[data-jour]');
    if (!b || b.disabled || e.pointerType !== 'mouse' || e.button) return;
    geste = { ajoute: !choisis.has(b.dataset.jour!) };
  });
  boite.addEventListener('pointerover', (e) => {
    const b = (e.target as HTMLElement).closest<HTMLButtonElement>('button[data-jour]');
    if (!geste || !b || b.disabled || !(e.buttons & 1)) return;
    mettre(b.dataset.jour!, geste.ajoute); dernier = ''; marquer();
  });
  addEventListener('pointerup', () => { setTimeout(() => { geste = null; }); });
  boite.addEventListener('click', (e) => {
    const b = (e.target as HTMLElement).closest<HTMLButtonElement>('button[data-jour]');
    if (!b || b.disabled) return;
    const c = b.dataset.jour!, ajoute = geste ? geste.ajoute : !choisis.has(c);
    if (e.shiftKey && dernier) {
      const [x, y] = [dernier, c].sort();
      boite.querySelectorAll<HTMLButtonElement>('button[data-jour]:not(:disabled)').forEach((q) => { if (q.dataset.jour! >= x && q.dataset.jour! <= y) choisis.add(q.dataset.jour!); });
    } else mettre(c, ajoute);
    dernier = c; marquer();
  });

  let n = options.mois();
  addEventListener('resize', () => { if (options.mois() !== n) { n = options.mois(); dessiner(); } });
  dessiner();
  return {
    dessiner,
    aller: (pas: number) => { decalage = Math.max(0, Math.min(13 - options.mois(), decalage + pas)); dessiner(); return { debut: decalage === 0, fin: decalage >= 13 - options.mois() }; },
    vider: () => { choisis.clear(); dernier = ''; marquer(); },
    retirer: (jours: string[]) => { jours.forEach((j) => choisis.delete(j)); marquer(); },
    choisis,
  };
}
