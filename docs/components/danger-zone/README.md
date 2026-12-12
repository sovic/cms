# Danger zone

Red card with irreversible actions (delete, permanent delete, ...) at the bottom of an admin edit / detail page.

| Template                                                    | Purpose                               |
|-------------------------------------------------------------|---------------------------------------|
| `@CmsBundle/admin/macros/card.html.twig` → `danger_zone()`  | the card: title, warning text, buttons |

## Parameters

| Parameter     | Description                                                                  |
|---------------|------------------------------------------------------------------------------|
| `title`       | card title, e.g. `Nebezpečná zóna`                                           |
| `buttons`     | HTML of the buttons / forms, rendered in a wrapping flex row (`gap-3`)       |
| `description` | optional warning text above the buttons, escaped                             |

## Usage

```twig
{% import '@CmsBundle/admin/macros/card.html.twig' as card %}

{% set buttons %}
    <form method="post" action="{{ path('admin:project:delete', {'id': project.id}) }}" class="m-0">
        <input type="hidden" name="_token" value="{{ csrf_token('delete_project_' ~ project.id) }}">
        <button type="submit"
                class="btn btn-sm btn-light-danger"
                onclick="return confirm('Opravdu smazat projekt {{ project.name|e('js') }}?')">
            <i class="ki-outline ki-trash me-1"></i>Smazat projekt
        </button>
    </form>
{% endset %}
{{ card.danger_zone('Nebezpečná zóna', buttons, 'Smazáním projektu se odstraní i všechny úkoly.') }}
```

- Buttons use the light danger variant (`btn-sm btn-light-danger`), a secondary action (e.g. temporary delete) may
  use `btn-light-warning`; push the main destructive button to the right with `ms-auto` when there are more.
