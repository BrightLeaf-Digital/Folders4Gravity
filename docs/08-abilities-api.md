# Abilities API, REST and AI Assistants

On WordPress 6.9 and later, the plugin registers what the Form Folders and
View Folders pages can do with the WordPress Abilities API. AI assistants
(through an MCP server), automation tools and scripts can then organize your
forms and Views without opening the admin screens. Older WordPress versions
have no abilities; everything else works the same.

Each ability is also available over REST at
`/wp-json/wp-abilities/v1/abilities/f4g/{ability}/run`, authenticated as a
WordPress user, for example with an application password. The two list
abilities take `GET`. All others take `POST` with a JSON body of
`{"input": {...}}`. `GET /wp-json/wp-abilities/v1/abilities?category=gravityops`
lists the abilities with their input and output schemas.

### Permission

The abilities need the same permission as the page with the folders:
`gravityforms_edit_forms` for forms, `edit_gravityviews` for Views.
Administrators have both. A View can only be moved by somebody who may edit
it. The abilities for Views exist only while GravityView is active.

### Abilities

| Ability | What it does |
|---------|--------------|
| `f4g/list-form-folders`, `f4g/list-view-folders` | The folders in the order of the page, with what is in each, and what is in no folder. Inactive and trashed forms are listed too, with their status. |
| `f4g/create-form-folder`, `f4g/create-view-folder` | Creates an empty folder. |
| `f4g/rename-form-folder`, `f4g/rename-view-folder` | Renames a folder. Returns the previous name. |
| `f4g/move-forms-to-folder`, `f4g/move-views-to-folder` | Puts forms or Views in a folder, or takes them out with `folder_id` 0. More than one at a time needs a confirmation. |
| `f4g/delete-form-folder`, `f4g/delete-view-folder` | Deletes an empty folder. Needs a confirmation. |

Folders only organize the admin screens. None of these abilities changes a
form, a View or an entry.

### Moving Forms

``` wp-block-code
curl -X POST https://example.com/wp-json/wp-abilities/v1/abilities/f4g/move-forms-to-folder/run \
  --user "ada:application password" \
  -H "Content-Type: application/json" \
  -d '{"input": {"form_ids": [12], "folder_id": 40}}'
```

The answer says which folder each form was in, so that you can put it back.

### Confirming

Deleting a folder, and moving more than one form or View, takes two calls.
The first one changes nothing. It says what would happen, and returns a
`confirmation`:

``` wp-block-code
{
  "done": false,
  "message": "Nothing was changed. This would move 3 form(s) to the folder \"Donations\". Pass confirm: true and this confirmation to do it.",
  "confirmation": "1777628100.5f0c…"
}
```

(The answer also lists the forms, and the confirmation is longer.) The second
call is the same, plus `"confirm": true` and that `confirmation`. It works
once, for the same user and the same input, for 15 minutes, and only while
nothing it depends on has changed.

## Related

- [Folder Management](03-folder-management.md)
- [Folders4Gravity Compatibility And Known Limitations](07-known-limitations.md)
