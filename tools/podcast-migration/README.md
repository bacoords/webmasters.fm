# One-time audio import for the private rehearsal

`archive-importer.php.in` is a record of the importer used to copy the archive, not a plugin to ship to production. The exact public audio sources and byte counts were verified with one-byte range requests. To rehearse again, replace `__PRIVATE_REHEARSAL_HOST__` with the approved private test hostname, package the template as a regular plugin, verify the hostname and private visibility, and run **Tools → Webmasters audio rehearsal** as an administrator. Remove the importer after its run.

The importer only updates allowlisted existing episodes, requires the old audio URL to match on the episode block before any switch, checks byte counts, and leaves GUIDs, dates, notes, chapters, transcripts and artwork alone. It does not fetch arbitrary URLs from input, edit DNS, submit a feed or change visibility. The real importer is not needed after posts point to the imported attachments.
