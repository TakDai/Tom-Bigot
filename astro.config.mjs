// @ts-check
import { defineConfig } from 'astro/config';
import sitemap from '@astrojs/sitemap';

export default defineConfig({
  site: 'https://tom-bigot.fr',
  trailingSlash: 'ignore',
  integrations: [
    sitemap({
      // Incrustation OBS du chat et redirections vers la régie : pas des pages à indexer
      filter: (page) => !/\/(chat|config|live\/config)\/?$/.test(new URL(page).pathname),
    }),
  ],
});
