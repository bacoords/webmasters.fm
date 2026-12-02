# Podcast chapters

The **Podcast chapters** panel appears in the post settings for posts in the
**Webmasters FM** series. Paste one timestamp and title per line, then save the
post:

```text
00:00 Introduction
03:09 First topic
16:22 Second topic
```

Use `MM:SS` or `H:MM:SS`, start at zero, and put the timestamps in strictly
increasing order. Leave the field empty to remove the chapters from the feed.
The plugin does not change the post body, transcript, audio file, or existing
show notes, and it does not backfill old episodes.

## Agent workflow

1. Read the episode with `GET /wp-json/wp/v2/posts/{id}?context=edit` and verify
   that it is the intended episode and has the Webmasters FM series assigned.
2. Write the reviewed list using the WordPress REST API with post-edit
   credentials. Send only the chapters key, so unrelated metadata is untouched:

   ```json
   {
     "meta": {
       "wm_podcast_chapters": "00:00 Introduction\n03:09 First topic\n16:22 Second topic"
     }
   }
   ```

3. For a published, unprotected episode, verify that
   `GET /wp-json/webmasters/v1/chapters/{id}` returns your chapters and
   `/feed/podcast/webmasters-fm/` has exactly one `podcast:chapters` element
   on that episode. Keep chapter times within the duration of the audio.

The editor and REST API use the same post meta. A draft, password-protected
post, or post outside the Webmasters FM series does not expose chapter JSON.
If the Castos feed is protected, the chapter files are not served.

## Development

Run `npm ci && npm run build` in this plugin directory to rebuild the editor
script. The plugin uses the existing WordPress Scripts build; commit the build
files with changes to the editor source. The feed integration uses PHP's DOM
extension. If that extension is unavailable or the feed cannot be parsed,
the original feed is returned unchanged.
