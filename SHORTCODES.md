# Sakurairo 3.1 shortcodes

In the WordPress editor, open the block inserter and search for **Sakurairo**. You can also paste the examples below into a **Shortcode** block or the classic editor. The theme supports 18 shortcode names and 15 blocks. A single Callout block covers four notice styles.

## Notices and collapsible sections

Choose the notice type from the Callout block toolbar. A collapsible section can contain another shortcode.

```text
[task]Read the installation guide.[/task]
[warning]Back up your site first.[/warning]
[noway]This service is unavailable.[/noway]
[buy]Your settings were saved.[/buy]

[collapse title="What changed?"][label color="info"]New[/label] Search now includes a preview.[/collapse]
```

## Cards, conversations and video

```text
[ghcard path="mirai-mamori/Sakurairo" cache="21600"]
[showcard title="Documentation" img="https://example.org/cover.jpg" icon="fa-regular fa-bookmark" color="#ffffff"]https://docs.fuukei.org/[/showcard]
[conversations username="editor" direction="row-reverse"]See you tomorrow.[/conversations]
[vbilibili]BV1xx411c7mD[/vbilibili]
[steamuser]76561198000000000[/steamuser]
```

- **GitHub** accepts `owner/repository` or the full GitHub URL. Cache duration is in seconds, with a six-hour default and a five-minute minimum. If GitHub goes offline, the card shows the last successful result when available.
- **ShowCard** uses the enclosed destination URL. You can supply a `link` attribute instead.
- **Conversations** accepts a WordPress login name or an `avatar` URL. Set `direction` to `row` for the left side or `row-reverse` for the right.
- **Bilibili** accepts a full BV or av identifier. A shortcode can contain several IDs separated by spaces.
- **Steam** requires a Steam API key in the theme settings. Replace the example with your own 17-digit Steam ID.

## Checkboxes, labels and progress

```text
[checkbox inline="true" checked="true"]Read the guide[/checkbox]
[label color="warning" shape="round"]Beta[/label]
[progressbar color="success" progress="42.5"]Translation[/progressbar]
```

Checkboxes reflect the initial state you set. Visitor clicks are not saved. Labels accept `info`, `warning` and `severe`. Progress is clamped to 0–100. Use the enclosed content for a formatted caption or supply a `label` attribute.

## Timeline

Enter one event per line. Separate the date, title and optional description with `|`. In the Timeline block, enter just the rows and choose the layout and color in the sidebar.

```text
[timeline layout="vertical" accent="match"]
2025|Planning
2026|Development|[label]Beta[/label] First public test
2027|Release|Version 3.1
[/timeline]
```

Use `vertical` or `horizontal` for layout. The optional `icon` accepts Font Awesome classes. The timeline accent and progress bar color both accept `default`, `match`, `info`, `success`, `warning`, `danger` and `rose`.

## Hidden text, dates and literal examples

```text
[hidden type="blur" tip="Reveal answer"]The answer is 42.[/hidden]
[post_time format="Y-m-d"]
[post_modified_time format="Y-m-d H:i"]
[noshortcode][task]Show this example without executing it.[/task][/noshortcode]
```

Hidden text is a visual spoiler effect. Its contents remain in the page HTML. Use `background` for an opaque cover or `blur` for a soft blur. The date blocks use the post's publication or last modification time and accept PHP date formats.

Existing 3.0.11 static callouts, conversations and ShowCards remain editable. Use the block's **Transform** menu to switch to the new dynamic version.
