// @ts-check
import { defineConfig } from 'astro/config';
import sitemap from '@astrojs/sitemap';

export default defineConfig({
  site: 'https://tom-bigot.fr',
  trailingSlash: 'ignore',
  integrations: [
    sitemap({
      // Pages techniques (régie, incrustation OBS, redirections) : hors sitemap
      filter: (page) => !/\/(config|chat|live\/config|404)\/?$/.test(new URL(page).pathname),
    }),
  ],
});
