## Content Advanced Search Setup

The content module now supports Elasticsearch-backed advanced search through FOSElasticaBundle.

### Default connection

The app reads the Elasticsearch endpoint from:

```env
ELASTICSEARCH_URL="http://127.0.0.1:9200"
```

### Start Elasticsearch

Install and run an Elasticsearch 7.17 server locally, or point `ELASTICSEARCH_URL` to an existing Elasticsearch 7 endpoint.

### Build the content index

Run:

```bash
php bin/console fos:elastica:populate
```

This creates and fills the `content_dev` index in development.

### Useful commands

```bash
php bin/console fos:elastica:reset
php bin/console fos:elastica:populate
php bin/console fos:elastica:search content "sleep"
```

### Runtime behavior

- If Elasticsearch is running and populated, content searches with a keyword use the Elasticsearch index.
- If Elasticsearch is unavailable, the app falls back to the Doctrine-based search automatically.
- Category/type-only filtering without a keyword still uses the normal Doctrine query flow.
