import {themes as prismThemes} from 'prism-react-renderer';
import type {Config} from '@docusaurus/types';
import type * as Preset from '@docusaurus/preset-classic';

const config: Config = {
  title: 'TEC Bot Guard',
  tagline: 'Block, cache, and rate-limit bot traffic on The Events Calendar archives',
  favicon: 'img/tec-bot-guard-icon.png',

  future: {
    v4: true,
  },

  url: 'https://managingwp.github.io',
  baseUrl: '/tec-bot-guard/',
  organizationName: 'managingwp',
  projectName: 'tec-bot-guard',
  trailingSlash: false,

  onBrokenLinks: 'throw',
  onBrokenAnchors: 'throw',
  markdown: {
    hooks: {
      onBrokenMarkdownLinks: 'throw',
    },
  },

  i18n: {
    defaultLocale: 'en',
    locales: ['en'],
  },

  presets: [
    [
      'classic',
      {
        docs: {
          path: '../docs',
          routeBasePath: '/',
          sidebarPath: './sidebars.ts',
          editUrl: 'https://github.com/managingwp/tec-bot-guard/edit/main/docs/',
        },
        blog: false,
        theme: {
          customCss: './src/css/custom.css',
        },
      } satisfies Preset.Options,
    ],
  ],

  themes: [
    [
      '@easyops-cn/docusaurus-search-local',
      {
        hashed: 'filename',
        language: ['en'],
        indexBlog: false,
        docsDir: ['../docs'],
        docsRouteBasePath: '/',
      },
    ],
  ],

  themeConfig: {
    image: 'img/tec-bot-guard-icon.png',
    colorMode: {
      defaultMode: 'light',
      disableSwitch: false,
      respectPrefersColorScheme: true,
    },
    navbar: {
      title: 'TEC Bot Guard',
      logo: {
        alt: 'TEC Bot Guard',
        src: 'img/tec-bot-guard-icon.png',
      },
      items: [
        {
          type: 'docSidebar',
          sidebarId: 'docs',
          position: 'left',
          label: 'Docs',
        },
        {
          href: 'https://github.com/managingwp/tec-bot-guard',
          label: 'GitHub',
          position: 'right',
        },
      ],
    },
    footer: {
      style: 'dark',
      links: [
        {
          title: 'Docs',
          items: [
            {label: 'Getting started', to: '/getting-started/installation'},
            {label: 'Settings reference', to: '/reference/settings'},
            {label: 'WP-CLI commands', to: '/commands/wp-cli'},
          ],
        },
        {
          title: 'Project',
          items: [
            {label: 'GitHub', href: 'https://github.com/managingwp/tec-bot-guard'},
            {
              label: 'Releases',
              href: 'https://github.com/managingwp/tec-bot-guard/releases',
            },
            {
              label: 'The Events Calendar',
              href: 'https://theeventscalendar.com/',
            },
          ],
        },
      ],
      copyright: `Copyright © ${new Date().getFullYear()} TEC Bot Guard contributors.`,
    },
    prism: {
      theme: prismThemes.github,
      darkTheme: prismThemes.dracula,
    },
  } satisfies Preset.ThemeConfig,
};

export default config;
