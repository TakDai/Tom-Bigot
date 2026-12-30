import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const dist = new URL('../dist/', import.meta.url);
const lire = (chemin) => readFile(new URL(chemin, dist), 'utf8');

test('les pages du portfolio proposent la navigation commune', async () => {
  for (const chemin of ['index.html', 'contact/index.html', 'mentions-legales/index.html', 'projets/openbots/index.html']) {
    const html = await lire(chemin);
    const nav = html.match(/<nav\b[^>]*aria-label="Informations et assistance"[^>]*>([\s\S]*?)<\/nav>/);
    assert.ok(nav, `Navigation absente de ${chemin}`);
    for (const href of [
      '/mentions-legales/#editeur',
      '/mentions-legales/#donnees',
      '/mentions-legales/#cookies',
      '/mentions-legales/#conditions',
      '/contact/',
      'https://seeworld.fr/charte-graphique.html',
      'https://seeworld.fr/',
    ]) {
      assert.ok(nav[1].includes(`href="${href}"`), `Lien ${href} absent de ${chemin}`);
    }
  }
});

test('les destinations locales et les ancres existent après compilation', async () => {
  const mentions = await lire('mentions-legales/index.html');
  for (const id of ['editeur', 'donnees', 'cookies', 'conditions']) {
    assert.match(mentions, new RegExp(`id="${id}"`), `Ancre ${id} absente`);
  }
  const contact = await lire('contact/index.html');
  assert.match(contact, /<main\b/);
});
