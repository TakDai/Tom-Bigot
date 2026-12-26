// @ts-check
import { defineConfig } from 'astro/config';
import sitemap from '@astrojs/sitemap';

export default defineConfig({
  site: 'https://tom-bigot.fr',
  trailingSlash: 'ignore',
  // Thème clair : les blocs de code sont posés sur un fond clair
  markdown: { shikiConfig: { theme: 'github-light' } },
  integrations: [
    sitemap({
      // Pages techniques (régie, incrustation OBS, redirections) : hors sitemap
      filter: (page) => !/\/(config|chat|live|live\/config|agenda\/gestion|404)\/?$/.test(new URL(page).pathname),
    }),
  ],
});
