# Roadmap considerations

Notes on deferred work — things deliberately *not* done now, kept here so they aren't re-litigated from scratch later.

## Front-end `get_links()` lookup cost at very large list sizes

`MCLV_410_Plugin::check_for_410()` calls `get_links()`, which fetches every non-404 row (410 URLs + wildcard patterns) in one query and runs `preg_match()` against each until one hits, on every 404 request.

At normal scale (a few hundred to low thousands of entries) this is sub-millisecond to a few ms and not worth optimising. It only becomes a real cost if the 410 list grows into the tens of thousands of patterns — an unusual amount of permanently-removed content for a site to be carrying.

If that ever happens, the fix would be a fast-path exact-match lookup (`WHERE gone_key = %s`) for the (usually large majority) non-wildcard entries, falling back to the regex scan only for the wildcard subset. That's a real design change (new query path, possibly an index), not a quick patch — don't build it speculatively; only pick it up if there's evidence of an actual slow-404 problem in the wild.
