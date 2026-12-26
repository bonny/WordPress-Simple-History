---
name: changelog
description: Adds changelog entries to readme.txt following keepachangelog format. Use when updating the Unreleased section or documenting changes for a release.
allowed-tools: Read, Edit
---

# Add Changelog Entry

Add entries to the Simple History plugin's `readme.txt` changelog.

## Workflow

1. Ask user for the change description (if not provided)
2. Determine category: Added, Changed, Fixed, Deprecated, Removed, Security
3. Add entry under `## Changelog` → `### Unreleased`
4. If the entry names a feature not yet linked in this release, link it (see "Link features the first time they appear")
5. Confirm with user

## Format

```
-   Posts created through autosave in the block editor not being logged.
```

-   Start with `-   ` (hyphen + 3 spaces)
-   Do NOT repeat the category verb — the heading already says Added/Changed/Fixed, so don't start entries with "Added...", "Fixed...", etc.
-   Don't link issues: they are tracked privately in Obsidian, not on GitHub
-   End with period

## Writing Guidelines

Changelogs are for **humans, not machines**. Write for both technical and non-technical WordPress users.

**Write for the user:**

-   Explain what changed from the user's perspective, not what you did in the code
-   Name the outcome, not the mechanism: instead of "Optimized query" write "Improved performance on sites with large activity logs" — but keep it to that one clause, not a paragraph of scope
-   Replace jargon with clarity: avoid acronyms, internal class names, or hook names unless the audience is developers
-   Be specific: "Email reports using the wrong timezone" not "Bug fixes"

**Be honest and complete:**

-   Never hide breaking changes, deprecations, or security fixes
-   Be upfront about what changed and why — users trust changelogs that are transparent
-   Include all notable user-facing changes; selective entries undermine credibility
-   Mark experimental features with the `Experimental —` prefix (see "Experimental features" section below)

**Keep it concise — one line per entry:**

The model is the [Claude Code changelog](https://github.com/anthropics/claude-code/blob/main/CHANGELOG.md): one plain sentence per change that says what is different and stops. The changelog is the index, the release post has the full story.

-   **One sentence per entry.** This is the main rule. In 1,600 Claude Code entries only 2 % have a second sentence, while ours had one in up to a third (measured 2026-12-26). A second sentence is allowed only for something the user must do, such as turning on a setting.
-   **Aim for 60–140 characters, and never more than 190**, not counting link URLs. Shorter is fine: "Pinned events missing from the top of the log on SQLite."
-   **Under Fixed, name the problem the user saw**, and when it happened: "Changes on Settings → Permalinks not being logged." The heading already says it is fixed, so don't describe the new behavior too.
-   **Under Added and Changed, state what is there now.** Give numbers as "now X, up from Y" when there are any.
-   **Be exact, in everyday words.** Name the screen, setting or button. No praise ("much better", "powerful"), no reasons why the change was made.
-   If a condition matters, put it in the same sentence with "when", "on" or "after". Use a comma or a colon rather than an em dash.
-   Lead with the user-visible change. Stop there.
-   Drop "Previously…" contrast clauses. "Now logged" already implies it wasn't before — don't narrate the old behavior.
-   Cut inline examples, slug lists, and scope caveats (which events it does/doesn't fire on, edge cases, redaction rules, "existing installs unchanged"). A short location hint in parentheses is fine ("Tools → Export Personal Data"); a full enumeration is not.
-   Push the detail to the release post. Anything a curious user might want but most won't read belongs behind the release post link, not in the bullet.
-   Don't duplicate commit messages — curate and translate them into user-facing language.
-   Group related small changes into a single entry rather than listing each separately.
-   Omit internal refactors, code cleanup, and dev tooling changes unless they affect users.
-   Omit new PHP/JS functions, helpers, or APIs — these are internal and not user-facing (e.g., don't list `Helpers::get_filtered_history_url()`).
-   Cut implementation detail. Filter names, fallback chains, caching strategy, byte limits, index prefix lengths — these belong in the PR description, not the changelog.

We borrow Claude Code's **brevity**, not its structure: it uses a flat list so every line starts with "Added/Fixed", while Simple History keeps category headings — so don't add the verb prefix here (see the "Do NOT repeat the category verb" rule above).

**Keep the category headings.** `Changelog_Parser` reads them: the "What's new" box counts features and fixes per heading, and a flat list would count as nothing. They also suit our size, about 10–20 entries per release. Leave out headings without entries.

**Too long → tightened (real examples):**

These are all from the 5.29.0 changelog — each ran 2–3 sentences with "Previously…" clauses, enumerations, and scope caveats. Tightened to one line:

```
❌ Overview action links on user, plugin, post, and media events — "All users", "All plugins",
   "All posts" / "All pages" / "All `<custom-post-type>`", "All media". Also shown on delete
   events where the per-item link would dead-end. The "All users" link shows only on
   user-management events (profile updated, user created, user deleted), not on login, logout,
   failed-login, or session-destroy events.

✅ Overview action links ("All users", "All plugins", "All posts", "All media") on user,
   plugin, post, and media events.
```

```
❌ Simple History's activity log is now included in WordPress's personal-data export
   (Tools → Export Personal Data): the events a person performed are exported automatically.
   Previously the activity log was left out of export requests entirely.

✅ Activity log is now included in WordPress's personal-data export (Tools → Export Personal Data).
```

```
❌ New installs now create the history tables with `$wpdb->get_charset_collate()` (matching
   WordPress core's pattern since 4.2) instead of a hardcoded `CHARSET=utf8`. On modern hosts
   this means tables are created as `utf8mb4`, so they can store 4-byte UTF-8 characters
   like emoji in event context — previously a post title with an emoji could silently drop
   the entire context row, leaving log entries like `Updated ""` with no user attribution.

✅ New installs create history tables as `utf8mb4`, so emoji and other 4-byte characters in
   event context are preserved.
```

The pattern in every case: keep the user-visible change and a short location hint, cut the "Previously…" framing, the per-item enumerations, the edge-case scoping, and the mechanism. If a caveat genuinely matters to users (e.g. "existing installs unchanged"), it goes in the release post, not the bullet.

**Don't write:**

-   "Bug fixes" or "Various improvements" (too vague, tells users nothing)
-   "Updated code" or "Minor changes" (meaningless)
-   Raw commit messages or git log dumps
-   Internal hook/filter names in user-facing entries (put in developer docs instead)

## Categories

Use these standard categories from [Keep a Changelog](https://keepachangelog.com):

-   **Added** — New features and capabilities
-   **Changed** — Modifications to existing functionality
-   **Deprecated** — Features that will be removed in a future release
-   **Removed** — Features that have been eliminated
-   **Fixed** — Bug fixes
-   **Security** — Vulnerability patches (always include these, never hide them)

## Experimental features

Features gated behind the experimental features setting use a consistent prefix that signals the gating without drawing extra attention.

**Format:**

```
-   Experimental — Description of the feature, written like any other entry.
```

**Rules:**

-   Lead with `Experimental — ` (plain label + em-dash + space — no emoji, no bold).
-   Don't add "Requires experimental features to be enabled" or trailing "(experimental)" — the prefix already says it.
-   Place experimental entries at the **bottom** of their subsection (Added/Changed/Fixed/Security). Stable items first, experimental opt-ins after.
-   If a feature also has a developer-facing filter or hook to toggle it, mention that in the body of the entry, not as boilerplate.
-   Don't repeat the marker on continuation entries — every experimental bullet stands alone.

**Preamble in Unreleased:**

The Unreleased section starts with a one-line blockquote that explains what the marker means. This lives once at the top of Unreleased — don't duplicate it in older releases:

```
> Experimental entries are gated behind the experimental features setting (Settings → Simple History → Experimental). Enable it to try them, then share feedback so we know what to ship for everyone.
```

**Why this format:**

-   The plain `Experimental` prefix labels the entry without making it stand out — experimental opt-ins shouldn't compete with stable shipping changes for attention.
-   Leading the line (rather than trailing) keeps it consistent and easy to spot when you're looking for it.
-   Placing experimental items last in each section means readers focused on stable changes hit them only after the entries that apply to everyone.

**Examples:**

```
✅ Experimental — Failed application password authentication on REST API and XML-RPC requests is now logged as a warning…
✅ Experimental — "History" column on post and page list tables showing recent activity at a glance.
❌ "History" column on post and page list tables… (experimental)            (trailing tag — old format)
❌ "History" column on post and page list tables… Requires experimental features to be enabled.   (boilerplate phrase — superseded by the prefix)
❌ History column…                                                          (missing Experimental label)
```

## Short names on the main Added entries

Start the one to three most important **Added** entries of a release with a short bold name for the feature, a few words at most:

```
-   **Table view** for the event log. Sort and filter your events, save views and export them.
-   **Splunk forwarding**: send events to the Splunk HTTP Event Collector.
```

The "What's new" card shown to lapsed Premium customers (issue 15) uses these names as its bullet labels, and only entries with a bold name count as highlights. Leave small additions and `Experimental —` entries without one. The bold renders fine on wordpress.org.

## Link features the first time they appear

Many readers only see the latest release, often in WordPress's "View version details" popup during an update. When an entry names a feature that has its own page on simple-history.com (Premium, weekly email, table view, log forwarding, …), link the first mention of it in that release so curious readers can find out more. This is for readers, not SEO: wordpress.org makes readme links `nofollow`.

-   Link once per release: the first mention in that version's section, not again in later entries.
-   Link to the page about the feature (`/features/…`, `/support/…`), not the pricing page. Use `/add-ons/premium/` only when the entry is about Premium in general.
-   Only link pages that really cover the feature. Check the URL resolves (`curl -sIL`) and use the final URL after redirects.
-   One or two links per release. More starts to read like an ad, and wordpress.org reviewers dislike promotional readmes.
-   No links in Security or `Experimental —` entries. Experimental entries stay low-key, and most sites never see the feature.
-   Never link inside a bold feature name. `Changelog_Parser` reads a bold name only if it is plain text of at most 60 characters, so `**[Table view](…)**` drops the feature from the lapsed card's highlights. Link a later word in the entry instead.
-   Add UTM parameters so clicks show up in GA4:

```
?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_changelog_<feature>
```

```
-   The one-click [weekly email](https://simple-history.com/features/weekly-email-report/?utm_source=wordpress_org&utm_medium=plugin_directory&utm_campaign=documentation&utm_content=readme_changelog_weekly_email) offer and its confirmation now name everyone who will get the email.
```

These links don't affect the "What's new" box, which takes the first simple-history.com link whose slug ends in `-released` as the release post (see below). So never link a feature or support page whose URL ends in `-released`.

## Release summary paragraph

Each versioned section opens with a short summary paragraph, then the release post link on its own line (see "Release post link" below). It is read on wordpress.org and in WordPress's "View version details" popup, by someone deciding whether to update.

-   Open with a concrete statement of the main change: "Two-factor logins are logged when the code is accepted." Not a question ("Too many events…?") and not "This release is about…".
-   One to three sentences. Leave out fixes ("and some minor fixes here and there") and requirements ("Requires Simple History 5.34.0"); the sections below cover them.
-   Plain text: no emoji, no italics or bold.
-   Premium versions get a summary too.

```
### 5.35.0 (October 2026)

Two-factor logins are logged when the code is accepted, and only administrators see IP addresses. Also new: suggested privacy policy text and simpler weekly email settings.
[Screenshots and details in the release post](https://simple-history.com/2026/simple-history-5-35-0-released/)
```

## Release post link

The plugin's "What's new" box (issue 15) finds the release post by its URL, not by the link text: the first `simple-history.com` link in the version's section whose slug ends in `-released`. Slugs are fixed: `simple-history-X-Y-Z-released` for core and `premium-X-Y-Z-released` for Premium. Links to feature pages in the summary are ignored.

So the link text is free. Don't fall back to "Read more" every time; pick what fits the release and vary it between versions. When drafting, suggest two or three options to Pär:

-   `[Screenshots and details in the release post](…)`: the default, says why to click.
-   `[What's new in 5.36.0](…)`: short, for a small release.
-   `[See the table view in action](…)`: names the headline feature, for a release built around one thing.
-   `[Release post for 5.36.0](…)`: plain, when nothing else fits.

## Unreleased Section

Always maintain an `### Unreleased` section at the top of the changelog. This lets users see what's coming and makes it easy to promote entries into a versioned release.

When releasing, move Unreleased entries into a new versioned section with the release date.

## Release: the "What's new" update notice

Optional, for feature releases only (see the `release` skill, step 4): add the **in-plugin "Highlights in this version"** notice that users see when they update. Small releases skip it. It's separate from `readme.txt`:

-   File: `inc/services/class-simple-history-updates.php`
-   Register `add_filter( 'simple_history/pluginlogger/plugin_updated_details/simple-history/X.Y.Z', [ $this, 'on_plugin_updated_details_X_Y_Z' ] );` in `loaded()`
-   Add a matching `on_plugin_updated_details_X_Y_Z()` method returning 3 short highlight bullets + the release-post link (copy the previous version's method)

**Preview it** with the dev WP-CLI command (needs `SIMPLE_HISTORY_DEV`). Note the subcommand uses **underscores**, not dashes:

```bash
docker compose run --rm wpcli_mariadb \
  simple-history dev add_plugin_update_message --prev-version=<PREV> --version=<NEW>
```

This logs a fake "plugin updated" event; the highlights render in its event-details panel in wp-admin. `--version` defaults to the installed version. Premium has its own `on_plugin_updated_details_*` in the premium plugin — preview with `--plugin=simple-history-premium/simple-history-premium.php`.

## Examples

```
✅ Email reports showing 0 posts created when posts were autosaved in the block editor.
✅ Developer mode badge to improve debugging workflow.
✅ Performance on sites with large activity logs improved by optimizing database queries.
✅ `simple_history_log()` function — use `SimpleHistory\log()` instead. Will be removed in 6.0.
❌ Added developer mode badge (redundant — heading already says "Added")
❌ Fixed post creation (redundant — heading already says "Fixed")
❌ Bug fixes
❌ Updated code
❌ Refactored SimpleHistoryLogQuery class
❌ Various improvements and optimizations
```

## References

-   WordPress Developer Blog: [The Importance of a Good Changelog](https://developer.wordpress.org/news/2025/11/the-importance-of-a-good-changelog/)
-   Keep a Changelog: [https://keepachangelog.com](https://keepachangelog.com)

## Location

-   File: `readme.txt` (project root)
-   Section: `## Changelog` → `### Unreleased`
-   If Unreleased doesn't exist, create it after `## Changelog`
