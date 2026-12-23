import type {SidebarsConfig} from '@docusaurus/plugin-content-docs';

const sidebars: SidebarsConfig = {
  docs: [
    'index',
    {
      type: 'category',
      label: 'Getting started',
      collapsed: false,
      items: [
        'getting-started/installation',
        'getting-started/configuration',
      ],
    },
    {
      type: 'category',
      label: 'Guides',
      items: [
        'guides/how-it-works',
        'guides/caching',
        'guides/date-window',
        'guides/request-logging',
        'guides/tag-filter',
        'guides/server-side-config',
      ],
    },
    {
      type: 'category',
      label: 'Commands',
      items: ['commands/wp-cli'],
    },
    {
      type: 'category',
      label: 'Reference',
      items: ['reference/settings', 'reference/actions-and-filters'],
    },
    {
      type: 'category',
      label: 'Contributing',
      items: ['contributing/development', 'contributing/load-testing'],
    },
    {
      type: 'category',
      label: 'History',
      items: [
        'history/changelog',
        'history/research',
        'history/results',
        'history/calendar-crawl-guard-analysis',
        'history/plans',
      ],
    },
  ],
};

export default sidebars;
