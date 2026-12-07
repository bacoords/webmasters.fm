# Webmasters Podcast cutover checklist

This is preparation only. A production host change is a separate step.

1. Back up Pressable and capture the working Cloudflare apex/www origin records and TLS settings for rollback. Freeze episode edits during the final comparison. Compare production posts to the rehearsal and transfer changes selectively; a full database push from the old host would overwrite the new episode blocks.
2. Keep the WordPress.com site on the reviewed migration plugin. The new episode blocks and attachment associations live in the rehearsal database. The private-only one-time importer is review material, not a runtime dependency.
3. On the authorized cutover, point the existing domain at WordPress.com using its connection instructions, make the site public, and enable the existing Cloudflare Bulk Redirect List for the exact old episodes. Keep the original feed URL as canonical:
   `https://webmasters.fm/feed/podcast/webmasters-fm/`
4. Check the production feed with no login. It should contain every current episode under the same GUID, one Jetpack-tracked enclosure with the original byte size and duration, and the original episode artwork, formatted show notes, chapter and transcript links. Verify the signed-out enclosure serves the full audio and supports byte ranges. Do not submit the test feed or create a new listing.
5. Verify the old individual MP3 redirects (the corresponding public Cloudflare objects should stay available), the chapter and transcript URLs, and the existing show in Apple Podcasts, Spotify, and Pocket Casts. Check playback, artwork and show-note links. Check any independently linked `/podcast-player/` embeds separately.
6. Keep Pressable running until podcast apps have refreshed. If there are missing items, duplicate GUIDs, broken audio or unexpected app behavior, restore the captured Cloudflare origin settings. Existing Cloudflare audio stays available throughout.

## Guest archives

Deploy the updated WM Functionality plugin, then save Settings → Permalinks once so WordPress rebuilds the existing `/speaker/` routes. Check a guest archive, its episode links, and a guest image on an episode. The plugin reuses the historical `speaker` taxonomy and term image metadata; do not recreate or reassign terms if those rows are already present. If any are absent on the destination, compare with the source before restoring only the missing records. The podcast feed should be unchanged.

[Legacy redirect rules](legacy-podcast-downloads.md) · [Migration plugin](../../wp-content/plugins/webmasters-feed-covers/README.md) · [One-time importer notes](../../tools/podcast-migration/README.md)
