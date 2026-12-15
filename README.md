# Anchors for TYPO3—Readable Jump Links to Content Elements

TYPO3 lets editors link to a single content element, and the link ends in
`#c123`. It works, but nobody can read it and nobody can type it.

Anchors adds one optional field to every content element. Enter `pricing`,
and the element can be reached at `…/your-page#pricing`. Links that editors
set in the link browser or the rich text editor point to the readable anchor
automatically, in the language the link points to. Old `#c123` links keep
working.

What sets it apart: the anchor arrives in your templates as
`{record.anchor}`, without a data processor or ViewHelper, and editors are
warned when two elements on the same page use the same anchor—per language,
and per workspace.

## Compatibility

TYPO3 v13.4 LTS and v14, PHP 8.2+.

## Installation

```bash
composer require b13/anchors
vendor/bin/typo3 extension:setup -e anchors
```

Every content type except the divider now has the field **Anchor**, below the
header fields.

The field alone changes nothing in the frontend: your templates have to
render the anchor as `id`. Do this before editors start to fill the field.
Links are rewritten to the readable anchor as soon as an element has one, and
they lead nowhere on a page whose template still renders `id="c123"` only.

If your site uses the fluid_styled_content templates, add the site set
**Anchors: readable ids in fluid_styled_content** (`b13/anchors-fluid-styled-content`)
to your site. That's it: elements render their readable anchor as `id`.

With your own content element layout, replace the hard-coded `c{data.uid}`
with the record's anchor, and keep the default ids for existing links:

```html
<div id="{record.anchor}" class="frame">
    <f:for each="{record.anchorAliases}" as="anchorAlias"><span id="{anchorAlias}"></span></f:for>
    …
</div>
```

`record` is available in content elements in TYPO3 v14 and with the
`record-transformation` data processor in v13.

Smoke test: enter `pricing` as anchor of a content element, link to it from
another element with the link browser (page plus content element), and open
the page. The link ends in `#pricing`, and the element has `id="pricing"`.

## How It Works

**One field per content element.** The value is cleaned when the record is
saved: lowercase letters, digits, `-` and `_`, umlauts transliterated, at most
64 characters, HTML tags removed. `Über uns` becomes `ueber-uns`,
`<strong>Pricing</strong>` becomes `pricing`, `Price <100` becomes
`price-100`. The field is optional; without a value the element keeps `#c123`.

**In templates.** Every `tt_content` record object gets two extra properties:

| Property | Value |
|---|---|
| `record.anchor` | The readable anchor, otherwise `c` + uid |
| `record.anchorAliases` | The remaining `c` + uid ids: the default language uid and, for a translation, the uid of the translated record |

`record.uid` is not touched. TYPO3 needs the integer uid for edit links,
relations, workspaces, and cache tags.

**Links.** Links to content elements (`t3://page?uid=12#123`, as the link
browser stores them) are rendered with the readable anchor the target page
shows in the language it is rendered in. That follows the site, the
translation, and the fallback type of the target page, not of the page that
contains the link. Hidden elements, elements without an anchor, and elements
the target page does not show in that language keep `#c123`.

Pages with such a link are cached with the tag `tx_anchors_<uid>` of the
linked element and `tx_anchors_page_<uid>` of its page. They are flushed when
the anchor, the visibility, the page, or the language of the element changes,
when it is deleted, restored, moved, or translated, and when a translation of
the target page is created, hidden, shown, or deleted, or its `l18n_cfg`
changes. Deleting a page also flushes the pages that link to content on its
subpages. Changes in a workspace flush them when they are published, not
before. Other changes, like a corrected typo or a new page title, leave the
linking pages in the cache.

**Languages.** The anchor is stored per language. A translation takes over the
anchor of the default language and follows it when it changes, until an
editor switches the field to a custom value (the usual TYPO3 "Value of default
language" toggle). An element on the German page can therefore be `#preise`
while the English one is `#pricing`, or both can be `#pricing`.

**Duplicates.** After saving, editors see a warning when another element on the
same page uses the same anchor in the same language. In a workspace, elements
count with their workspace version; elements deleted in the workspace do not
count. Elements set to "All languages" collide with every language. The value is
saved as entered, nothing is renamed. Editors are also warned about values that
look like a default id (`c99`), reserved ids, plain numbers (TYPO3 links
`#2024` as `#c2024`), and input that has no usable characters and is saved
empty.

An element is checked when its anchor, page, or language is saved, when it is
copied or moved, and when it is restored from the recycler. A copy keeps the
anchor of the original, so copying an element within its page always warns.
Hidden elements count, because they will be shown later. Publishing a
workspace is not checked. On the command line, in the scheduler, and in
imports the warning goes to the system log instead.

## Configuration

Admin Tools → Settings → Extension Configuration → **anchors**

| Setting | Default | What It Does |
|---|---|---|
| `enabledTypes` | empty (all) | Comma-separated CType values that get the field |
| `disabledTypes` | `div` | CType values that never get the field |
| `reservedAnchors` | `top,main,content,header,footer,navigation,nav,menu` | Ids your page templates already use; editors are warned |

The field is added to content types after all extensions registered theirs, so
containers, plugins, and Content Blocks get it too. Flush the caches after
installing another extension that adds content types.

Grant the field to editor groups like any other excluded field
(**Allowed excludefields** → **Page Content: Anchor**).

## Limitations

- The section index menus of fluid_styled_content (`menu_section`,
  `menu_section_pages`) build their links in Fluid and still use `#c123`. The
  links work, because the default ids are kept as aliases.
- Two elements with the same anchor on one page produce a duplicate id in
  the frontend. Editors get a warning when they save; the extension does not
  rename anything on its own.
- Renaming an anchor breaks bookmarks and external links to the old name.
  There is no history of old anchors. Links set in TYPO3 follow the new name.
- The default ids are rendered on empty `span` elements inside the element.
  CSS or JavaScript that targets `#c123` as the element itself needs the
  readable anchor instead.
- Changes that bypass the DataHandler (SQL, imports that write to the
  database directly) and changes of the site configuration, like the fallback
  type of a language, are not detected. Flush the page cache after them.
- An element that becomes visible or invisible by its start or stop time shows
  up in links on other pages once their cache expires or is flushed.

## Issues and Contributions

Bug reports and pull requests are welcome on
[GitHub](https://github.com/b13/anchors/issues). Please include your TYPO3 and
extension version.

## Security

Please report security issues to [security@b13.com](mailto:security@b13.com),
not to the public issue tracker. See [SECURITY.md](SECURITY.md) for the
reporting process and what to expect.

## License

GPL-2.0-or-later—see [LICENSE](LICENSE).

## Credits

Anchors was created by David Steeb and is maintained by
[b13 GmbH](https://b13.com/?utm_source=readme&utm_medium=referral&utm_campaign=anchors), Stuttgart, Germany.

[Find more TYPO3 extensions we have developed](https://b13.com/typo3-extensions?utm_source=readme&utm_medium=referral&utm_campaign=anchors)
that help us deliver value in client projects. As part of our work, we focus on
testing and best practices to ensure long-term performance, reliability, and
results in all our code.
