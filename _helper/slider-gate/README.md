# YukiCat Slider on-demand loading

Applies only to the site's exact HTTPS origin guard and only to known
YukiCat Slider 1.0.15 frontend/init handles and same-origin URLs, with no
custom enqueue metadata or consumers. Unknown versions/customized script
registration use WordPress's original enqueues. No plugin, spoiler,
Gutenberg asset, PJAX selector or markup changes.

The small theme script checks existing slider markup and rechecks on
pjax:complete, pjax:end and post-load. It does not observe arbitrary DOM
mutations on a widget-free page. If other code inserts a slider outside
those lifecycle events, it should dispatch post-load. After installation
the original plugin handles subsequent widgets as before. Same page
navigations load the two files only once. Widget pages still download
both original files plus the small loader when they need it.

Private WordPress 7.2 loopback A/B with both exact public 1.0.15 asset
files, same HTML and simulated standard registration: cold widget-free
homepage slider-related responses 38,282 bytes to 4,518 bytes plus about
789 bytes of inline configuration markup. Not a page-wide speed score.
Pi Chromium confirmed same-document Home → Bamboo → Back → revisit, and
fresh direct Bamboo: both images rendered, unchanged slider height,
touch handle x=215→275, no duplicate plugin downloads. Version, inline
metadata and dependency fail-open cases passed. Fake load failure checks:
single flight, nonce propagation, retry failed initializer only.

Before any production rollout verify actual plugin registration / CSP /
HTML and CDN caches on deployment staging. Roll back by reverting this
commit rather than touching plugin files.
