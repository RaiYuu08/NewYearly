/* assets/js/app.js — shared vanilla JavaScript.
// Placeholder for team-wide scripts.
// Delete confirmation for delete buttons (data-confirm attribute).
document.querySelectorAll('[data-confirm]').forEach(function(btn) {
    btn.addEventListener('click', function(e) {
        if (!confirm(btn.getAttribute('data-confirm'))) {
            e.preventDefault();
        }
    });
});
*/
