# What is it?

CLI toolbox for WP devs

## Releasing new versions

1. Update the composer.json file with the new version number
2. Update `Version` comment in the `wordpress-developer-toolbox.php` file
3. Update the `ONION_WORDPRESS_DEVELOPER_TOOLBOX_VERSION` constant in the `wordpress-developer-toolbox.php` file
4. Update this `README.md` file as appropriate
5. Push those changes to the repo
6. Publish a tagged release that matches the new version number

## Running the tests

The unit tests live in `tests/Unit` and need PHPUnit 10 or later, but not WordPress. From the plugin folder:

```
phpunit
```

If PHPUnit is not installed globally, point at any copy, e.g. `php /path/to/vendor/bin/phpunit`. They cover the page audit validators, the validator factory, the page snapshot model and the URL helper, one test class per class under `src`. The commands, and services that call WordPress, are not covered.

## Local config file format

The tool will, by default, look for a `.onionbox-config.json` file by traversing up the directory tree. Typically this should be stored in the project root folder.

This file contains project specific configuration for each command so that it can be run with just `wp onionbox [subcommand]`. This is the file that is used for configuration during pipeline runs.

This configuration can be ignored using the `--ignore-local-config` flag.

If you set a `reporting_url` an you are not running on `local` or `lando` as an environment, then the output from the audits will also be sent to that URL as a POST

Example format:
```
{
    "local_config_version": 1,
    "project": {
        "name": "royal-salute",
        "id": "917dda71-8bd8-43a1-bdf6-2ae47bfbc3e5"
    },
    "reporting_url": "https://onionbox.totalonion.com/api/log",
    "environments": {
        "lando": {
            "base_url": "https://royal-salute.lndo.site",
            "headers": {
                "Authorization": "Basic cGVybm9kcmljYXJkOnN0YWdpbmc="
            }
        },
        "test": {
            "base_url": "https://test-royal-salute.pantheonsite.io",
            "headers": {
                "Authorization": "Basic cGVybm9kcmljYXJkOnN0YWdpbmc="
            }
        }
    },
    "tools": {
        "sitemap": {
            "flags": {
                "verbose": true,
                "quiet": true,
                "format": "json",
                "expected-post-types": "page,article,drink,product",
                "progress": true,
                "check-links": false,
                "check-hreflangs": true
            }
        },
        "ldjson": {
            "flags": {
                "verbose": true,
                "quiet": true,
                "format": "json",
                "target-post-types": "drink,product",
                "follow-links": true,
                "progress": true
            }
        }
    }
}
```

## Help

`wp help onionbox`

### Global options

The following options can be used with all sub-commands.

```
  [--format=<stdout|json>]
    The output format of the command. Defaults to stdout
  
  [--ignore-local-config]
    Don't parse the .onionbox-config.json

  [--verbose]
    Show passes as well as failures, and extra info in general.

  [--vverbose]
    Dump out the even more info. Only use this if you are testing individual posts, or you really like large log files
```

### Redirection Audit

Audit http redirects from the Redirection plugin to check for 404's, loops etc

```
  wp onionbox redirection-audit

  [--export-only]
    Just export the redirects from Redirection. Don't run the audit. All flags other than --module are irrelevant

  [--module=<wordpress|apache|nginx|all>]
    Which module to test. Defaults to 'all'

  [--max-redirects=<count>]
    How many redirects to follow before giving up. Defaults to 5.

  [--max-age=<days>]
    How many days since a redirect was hit is considered "old". Defaults to 365

  [--ids=<id>...]
    Array of redirect IDs to test. Useful for retesting a subset from an earlier full audit
  
  [--id-from=<id>]
    Start at <id> and continue
 
  [--id-to=<id>]
   End at <id>

  [--match-url=<url>]
    Check a single match-url. Copy and paste this into quotes from the Redirection page in wp-admin
```

### ld+json audit & validator

Checks URLs for valid ld+json Structured data

This currently uses the latest schema RDF from schema.org, saved to src/Validators/LdJson:
https://github.com/schemaorg/schemaorg/blob/main/data/releases/30.0/schemaorg-current-https.ttl

```
  wp onionbox ldjson 

  [--target-post-types=<post-type>...]
    Test all of a post type. Pass in a csv to do multiple

  [--target-path=<path>]
    Test a specific path

  [--target-ids=<ids>...]
    Test a specific post ID. Pass in a csv for multiple.

  [--follow-links]
    Follow things like image links to see if they are resolving correctly
```

### Page audit

Audits common on-page SEO items. Each page is fetched once, parsed once, and every selected check runs against it, so adding checks does not add requests (except `images`).

With no target flags every published post of every public post type is checked, except noindex posts and posts in WPML hidden languages. Like `ldjson`, only one of `--target-path`, `--target-post-types` and `--target-ids` is used, in that order.

**Which checks run:** by default every check except `images`. `--checks=headings,canonical` runs only those, `--checks=all` adds `images`, and `--skip-checks=duplicates` removes some from whatever would otherwise run. An unknown check name is an error.

| Check | What it flags |
|---|---|
| `headings` | No `<h1>` in `<main>`, the only `<h1>` outside `<main>`, skipped levels (`h2` to `h4`), empty headings (bad). More than one `<h1>`, first heading not the `<h1>`, hidden headings, duplicate headings, `<h1>` over `--max-h1-length`, no `<main>` element (warning). Headings in header, nav, footer and aside are not checked. |
| `canonical` | Missing, multiple, empty or relative canonical (bad). Not in `<head>`, on another domain, or pointing at a different page (warning). |
| `hreflang` | Missing tags, invalid codes or URLs, duplicates, no self-reference, an expected market missing or pointing at the wrong URL, a hidden/suppressed market listed (bad). No `x-default` (warning). Expected markets are the post's WPML translations, minus hidden/suppressed markets and `--hreflang-ignore-languages`. |
| `market-selector` | No selector, a visible market missing, a hidden/suppressed market listed, empty links (bad). A market linking to a different page than its translation (warning). Links are not requested. |
| `meta` | Missing or empty `<title>` or meta description (bad). Duplicate tags, or lengths outside the min/max flags (warning). |
| `opengraph` | Missing `og:title`, `og:type`, `og:image` or `og:url`, empty tags, relative `og:image` (bad). Missing `og:description`, `og:site_name`, `og:locale`, `og:url` not matching the canonical, `og:locale` not matching the page language (warning). |
| `twitter` | Missing or invalid `twitter:card`, empty tags, relative image (bad). Title, description or image missing with no `og:` fallback (warning). |
| `robots` | A `noindex` the CMS did not ask for, or a missing one it did (bad). `nofollow` (warning). Reads meta robots, googlebot and `X-Robots-Tag`. |
| `htmllang` | Missing `<html lang>`, or one in a different language to the page (bad). A different region (warning). |
| `duplicates` | The same title or meta description on several pages of one language (warning). Needs the whole run. |
| `timing` | The HTML taking longer than `--timing-warn` seconds (warning) or `--timing-bad` seconds (bad) to fetch. This is server response time, not browser DOM load, and is noisy against local sites and cold caches. |
| `images` | `src`, `srcset`, lazy-load `data-src`/`data-srcset`, `og:image` and `twitter:image` on this site's domain that do not give a 200 (bad), or that redirect (warning). One request per distinct image. |

Every page is also checked for its HTTP response: an error, non-200, non-HTML response, or a redirect (a warning if a Redirection rule explains it, bad if not, plus a warning for chains over one hop). A page that does not give a usable 200 is not checked further.

The JSON output matches `sitemap`: `stats`, a `summary` of counts per category, and an `issues` list of `severity`, `category`, `url` and `message`. Categories are prefixed with the check, e.g. `canonical_missing`.

```
  wp onionbox page-audit

  [--target-post-types=<post-type>...]
    Test all of a post type. Pass in a csv to do multiple

  [--target-path=<path>]
    Test a specific path or full URL

  [--target-ids=<ids>...]
    Test a specific post ID. Pass in a csv for multiple.

  [--exclude-suppressed-markets]
    Skip markets hidden with SEOPress Helper

  [--checks=<checks>]
    Csv of checks to run, or "all". Defaults to every check except images

  [--skip-checks=<checks>]
    Csv of checks to leave out

  [--fail-on=<none|bad|warning>]
    Exit with code 1 if a finding of this severity or worse is found. Defaults to none, so the audit does not block a pipeline unless asked to

  [--max-h1-length=<characters>]
    Defaults to 70

  [--title-length-min=<characters>] [--title-length-max=<characters>]
    Defaults to 30 and 60

  [--description-length-min=<characters>] [--description-length-max=<characters>]
    Defaults to 70 and 160

  [--hreflang-ignore-languages=<codes>]
    Csv of WPML language codes deliberately left out of the hreflang tags

  [--market-selector=<xpath>]
    XPath selecting the market selector's links. Pass "none" if the site has no selector

  [--timing-warn=<seconds>] [--timing-bad=<seconds>]
    Defaults to 1 and 3
```

Pipeline example:
```
wp onionbox page-audit --format=json --checks=headings,canonical,hreflang --fail-on=bad
```

### Sitemap audit

Checks that `sitemaps.xml` and every sub-sitemap are valid, and that every URL in them gives a 200.

- **Sitemaps**: must give a 200, be `text/xml` or `application/xml`, be well-formed XML with a `<sitemapindex>` or `<urlset>` root in the sitemaps.org namespace, have a full URL in every `<loc>`, valid `<lastmod>` dates, and stay within 50,000 entries / 50MB.
- **URLs** are requested without following redirects:
  - 3xx: a warning if a Redirection rule explains it (the sitemap should list the target), bad if not.
  - 401/403: bad, a private page is listed as public.
  - 404/410: bad, a routing problem.
  - 5xx: bad, a server error.
- **Hidden and suppressed markets** (WPML hidden languages, plus markets suppressed in onion-seopress-helper / pr-seopress-helper) must not appear anywhere in the sitemaps. Suppressed markets with their helper plugin inactive are bad.
- URLs on the live domain are rewritten to the Lando domain, so a local run never requests the live site. URLs on other domains are flagged and not requested.

Exits with code 1 if anything is bad, so it can fail a pipeline. With `--format=json` the output has `stats`, a `summary` count per kind of problem, and an `issues` list.

```
  wp onionbox sitemap

  [--sitemap=<root_sitemap_filename>]
    Which sitemap file to start at. Defaults to sitemaps.xml

  [--expected-post-types=<post-type>...]
    Warn about published, indexable posts of <post-type> (outside hidden markets) that are not in the sitemaps. Pass in a csv for multiple.

  [--check-links]
    Also check that every href, src, srcset (and lazy-load data-src/data-srcset) link on each page that points at this site gives a 200. Each link is checked once. Slow.

  [--staggered]
    This site uses staggered delivery: fail if no seopress-helper plugin is active, warn if no markets are suppressed.
```
