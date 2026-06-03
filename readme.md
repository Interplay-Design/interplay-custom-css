# Custom CSS

Add global and per-block CSS to your WordPress site by dropping files into `wp-content/uploads/custom-css/`. No code editing required after install.

## Install

1. Copy the `custom-css/` folder into `wp-content/plugins/`.
2. Activate the plugin in **Plugins → Installed Plugins**.
3. On activation, the plugin creates `wp-content/uploads/custom-css/global/` and `wp-content/uploads/custom-css/blocks/`, and copies the example file `blocks-examples/core-button.css` into `uploads/custom-css/blocks/`.

## Use

### Global CSS

Edit `wp-content/uploads/custom-css/global/style.css`. Applies site-wide (front-end + block editor).

If the file doesn't exist, create it. The plugin only enqueues it when it exists.

### Per-block CSS

Drop a CSS file at `wp-content/uploads/custom-css/blocks/{block-name}.css`. The filename must be the block name with `/` replaced by `-`:

| Block name        | Filename            |
| ----------------- | ------------------- |
| `core/button`     | `core-button.css`   |
| `core/image`      | `core-image.css`    |
| `core/quote`      | `core-quote.css`    |
| `core/cover`      | `core-cover.css`    |
| `vendor/card`     | `vendor-card.css`   |

These files **only enqueue on pages where that block actually renders**. A page with no `core/button` blocks doesn't fetch `core-button.css`.

### Example: button hover swap

See `blocks-examples/core-button.css` (also copied to `uploads/custom-css/blocks/core-button.css` on activation).

```css
.wp-block-button .wp-block-button__link {
    background-color: #2c2c2c;
    color:            #ffffff;
    transition: background-color 200ms ease, color 200ms ease;
}

.wp-block-button .wp-block-button__link:hover {
    background-color: #ffffff !important;
    color:            #2c2c2c !important;
}
```

Edit the colours, hit save, reload a page with a button — your change applies.

## How it works

The plugin uses three WordPress hooks:

| Hook                            | Loads                                                       |
| ------------------------------- | ----------------------------------------------------------- |
| `wp_enqueue_scripts`            | global CSS on the front end                                 |
| `enqueue_block_editor_assets`   | global CSS + all per-block CSS in the block editor          |
| `render_block`                  | per-block CSS on the front end (only when the block renders) |

The "lazy" per-block load is the `render_block` filter — it fires once per block as WordPress renders the page, and only enqueues the matching CSS file if it exists. The editor uses an "eager" load instead because blocks are rendered client-side there; we inject every per-block file as inline-style so previews match the front end.

See the comments at the top of `custom-css.php` for the full story.

## Uninstall

Deactivate the plugin. Your CSS files in `uploads/custom-css/` are preserved — they're not part of the plugin. Delete the folder by hand if you want them gone.

## License

GPL v2 or later.
