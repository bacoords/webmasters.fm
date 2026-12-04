# Legacy podcast download redirects

Import [legacy-podcast-downloads.csv](./legacy-podcast-downloads.csv) as a Cloudflare Bulk Redirect List. It contains 33 exact production URLs, each pointing to its existing public MP3 on `media.webmasters.fm`. The file is headerless and uses 302 during cutover. It does not change the RSS feed.

The list by itself does not redirect anything. Keep the matching Bulk Redirect Rule disabled until cutover is approved. Confirm that the production hostname is proxied in the account that owns the rule; hosting the MP3s on Cloudflare does not prove that requests for `webmasters.fm` pass through that account. If not, arrange an equivalent host-level rule before switching the domain. A legacy MP3 request on the private WordPress.com hostname currently returns nginx 404 rather than reaching the podcast page logic, so don't rely on a WordPress redirect alone.

At cutover, test an old address with HEAD (expect a 302 with the mapped Location) and a small byte-range GET following the redirect (expect 206 with audio/mpeg). Run that check for all 33 URLs and check a podcast app that already subscribed. Keep the original audio objects available. The list covers the URLs from RSS, not Castos's separate `/podcast-player/` embed URLs. Check whether any public pages still use those before retiring the old host.

Do not import this list into a rule that is already enabled without coordinating the cutover. The old URLs still work through Pressable today.
