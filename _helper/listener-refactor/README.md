# YukiCat downstream PJAX listener change

The theme checkout ships built bundles, not the frontend build workspace. The
two modified module snapshots in the baseline page.js source map match
[Fuukei/Sakurairo_Scripts d03c492](https://github.com/Fuukei/Sakurairo_Scripts/commit/d03c492c4ab59a904aceb852b2cdbffcf98f434c).
Neither fix was present on canonical scripts main 6190189 at review time.

Sakurairo_Scripts-pjax-listeners.patch is the readable source change against
that pin (git apply --check verified). The checked-in page.js is a narrow
generated-artifact splice for those two functions. Its companion source map
retains and adjusts surrounding mappings and anchors the two replacement
functions; it is not a claim of a complete deterministic upstream rebuild.
Reapply the readable patch when switching to a pinned full build rather than
re-running the current unpinned update workflow over this change.

Verification: controlled fake-clock checks against readable and compact
versions; on actual Pi WordPress article HTML a Chrome response override
substituted only this page.js. Initial then five synthetic PJAX re-inits:
baseline tracks 6 resize + 6 scroll (TOC) + 6 resize (Steam even without a card);
candidate reports 1 + 1 + 0. No-TOC teardown drops to zero and ordinary TOC
height is unchanged. This is a listener count, not a PageSpeed or FPS claim.

Production rollout: serve the fork's local core JS assets and invalidate the
page.js cache when promoting; IRO_VERSION alone was not bumped by this change.
No production deployment or upstream push was performed.
