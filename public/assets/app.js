document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-dismiss-flash]').forEach((button) => {
        button.addEventListener('click', () => {
            const flash = button.closest('[data-flash]');
            if (flash) {
                flash.remove();
            }
        });
    });

    const vehicleSelect = document.querySelector('[data-fare-select]');
    const farePreview = document.querySelector('[data-fare-preview]');

    if (vehicleSelect && farePreview) {
        const currency = vehicleSelect.dataset.currency || 'LKR';

        const updateFare = () => {
            const selectedOption = vehicleSelect.options[vehicleSelect.selectedIndex];
            const fare = Number(selectedOption?.dataset.fare || 0);
            const formatted = fare.toLocaleString('en-US', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2,
            });
            farePreview.textContent = `${currency} ${formatted}`;
        };

        vehicleSelect.addEventListener('change', updateFare);
        updateFare();
    }
});
