# Admin area

This directory is for officer-facing PHP pages. Protect every page with a session check, then verify the linked officer account is active and its member role can approve requests. Store authentication credentials in `officer_account`; never add passwords to SQL seed data. Shared PHP files live in `includes/`, while shared assets live in `assets/`.
