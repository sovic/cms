# Admin buttons with an icon

A `.btn` whose direct child is an `<i>` icon (Keenicons `ki-*`, Bootstrap Icons `bi-*`) is a flex container, set
globally in `src/Resources/public/css/custom.css`:

```css
.btn:has(> i):not(.btn-icon) {
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
```

The theme aligns `.btn > i` with `vertical-align: middle`, which leaves the icon a few pixels below the text. Centering
the flex items lines the icon up with the text. There is no need for `btn-flex`, `d-inline-flex align-items-center`
or a `<span>` around the text:

```twig
<button type="button" class="btn btn-sm btn-light-primary">
    <i class="ki-outline ki-plus fs-2"></i>
    Přidat osobu
</button>
```

- The space between the icon and the text comes from the theme's `padding-right` on `.btn > i`. Whitespace between
  flex items is dropped, so another leading element (a spinner) needs its own margin: `spinner-border-sm me-2`.
- The content is centered like the text of a plain button. `text-start` / `text-end` on the button align it to
  the start / end (full-width buttons).
- `btn-sm`: the label looks 1px high next to the icon, so the content is moved 1px down (padding) and the icon 1px
  back up (`position: relative`), only the text moves. Borderless buttons only (`btn-light-*`, `btn-primary`, ...,
  not `btn-outline` / `btn-bordered` / `btn-flush` ...), and not on a button with a padding utility (`py-*`,
  `pt-*`, `pb-*`), those are `!important`.
- Icon-only buttons (`btn-icon`) keep the theme layout.
- Display utilities (`d-none`, `d-block`, `d-md-inline-block`, ...) are `!important` and override the rule.
- Only an `<i>` that is a direct child counts. An icon wrapped in another element (an SVG in a `<span>`) needs
  `btn-flex` on the button.
