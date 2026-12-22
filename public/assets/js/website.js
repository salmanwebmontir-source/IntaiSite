/*
|--------------------------------------------------------------------------
| INTAISITE - WEBSITES MANAGEMENT
|--------------------------------------------------------------------------
| Handles Edit and Delete website modals.
| This file must be saved as: public/assets/js/websites.js
*/

document.addEventListener('DOMContentLoaded', function () {
    /*
    |--------------------------------------------------------------------------
    | EDIT WEBSITE MODAL
    |--------------------------------------------------------------------------
    */

    const editWebsiteModal = document.getElementById('modalEditWebsite');

    if (editWebsiteModal) {
        editWebsiteModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;

            if (!button) {
                return;
            }

            const websiteId = button.getAttribute('data-id') || '';
            const websiteName = button.getAttribute('data-name') || '';
            const websiteUrl = button.getAttribute('data-url') || '';
            const websiteInterval = button.getAttribute('data-interval') || '1';

            const idInput = document.getElementById('editWebsiteId');
            const nameInput = document.getElementById('editWebsiteName');
            const urlInput = document.getElementById('editWebsiteUrl');
            const intervalInput = document.getElementById('editWebsiteInterval');

            if (idInput) idInput.value = websiteId;
            if (nameInput) nameInput.value = websiteName;
            if (urlInput) urlInput.value = websiteUrl;
            if (intervalInput) intervalInput.value = websiteInterval;
        });
    }

    /*
    |--------------------------------------------------------------------------
    | DELETE WEBSITE MODAL
    |--------------------------------------------------------------------------
    */

    const deleteWebsiteModal = document.getElementById('modalDeleteWebsite');

    if (deleteWebsiteModal) {
        deleteWebsiteModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;

            if (!button) {
                return;
            }

            const websiteId = button.getAttribute('data-id') || '';
            const websiteName = button.getAttribute('data-name') || '';

            const idInput = document.getElementById('deleteWebsiteId');
            const nameElement = document.getElementById('deleteWebsiteName');

            if (idInput) idInput.value = websiteId;
            if (nameElement) nameElement.textContent = websiteName;
        });
    }
});
