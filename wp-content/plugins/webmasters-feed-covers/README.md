# Webmasters Podcast Migration

This is the compatibility plugin from the Jetpack Podcast rehearsal. It is not a deployment or a cutover.

- `webmasters-feed-covers.php` keeps the original RSS path and episode GUIDs, and adds formatted RSS show notes, corrects hosted enclosure lengths from attachment metadata, and supplies legacy chapter, transcript, cover art, and external-audio metadata where needed. It reuses the chapter parser in `wm-functionality`.
- `player.css` matches the Jetpack player to the theme's dark palette.
- `legacy-episodes.json` contains metadata for 33 previously published episodes. It does not include media files or transcript contents.

The rehearsal used regular posts with a Jetpack Episode block in a wide Group at the start of each episode. Those block attributes, the removal of the old Castos player from the saved Single template, and the Jetpack show configuration are database changes, not changes in this PR. The plugin still includes the fallback used earlier in the rehearsal for the old player slot.

Before cutover, verify the old feed URL and GUIDs in podcast apps, handle any cached Castos download URLs, and test a new episode end to end. Keep the original Cloudflare MP3s available for cached old download URLs. Direct Cloudflare downloads do not count toward Jetpack's podcast download stats.

Podcast RSS uses the same formatted summary and links in item `description` and `content:encoded` so apps do not show the entire web post. Ordinary feeds, the episode page, and separate chapters and transcript links are unchanged.
