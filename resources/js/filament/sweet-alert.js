import Swal from 'sweetalert2';

window.confirmChecklistDeactivation = async (component, checklistId) => {
    const isDarkMode = document.documentElement.classList.contains('dark')
        || document.body.classList.contains('dark');
    const result = await Swal.fire({
        icon: 'warning',
        title: 'Nonaktifkan pemeriksaan?',
        text: 'Riwayat QC yang sudah ada tetap tersimpan.',
        showCancelButton: true,
        confirmButtonText: 'Ya, nonaktifkan',
        cancelButtonText: 'Batal',
        reverseButtons: true,
        customClass: {
            popup: isDarkMode ? 'buyback-swal-popup buyback-swal-popup-dark' : 'buyback-swal-popup',
            title: 'buyback-swal-title',
            htmlContainer: 'buyback-swal-content',
            confirmButton: 'buyback-swal-confirm',
            cancelButton: 'buyback-swal-cancel',
        },
    });

    if (result.isConfirmed) {
        await component.call('deactivateChecklist', checklistId);
    }
};

window.confirmChecklistDelete = async (component, checklistId) => {
    const isDarkMode = document.documentElement.classList.contains('dark')
        || document.body.classList.contains('dark');
    const result = await Swal.fire({
        icon: 'warning',
        title: 'Hapus pemeriksaan?',
        text: 'Checklist yang sudah digunakan pada hasil QC tidak dapat dihapus.',
        showCancelButton: true,
        confirmButtonText: 'Ya, hapus',
        cancelButtonText: 'Batal',
        reverseButtons: true,
        customClass: {
            popup: isDarkMode ? 'buyback-swal-popup buyback-swal-popup-dark' : 'buyback-swal-popup',
            title: 'buyback-swal-title',
            htmlContainer: 'buyback-swal-content',
            confirmButton: 'buyback-swal-confirm',
            cancelButton: 'buyback-swal-cancel',
        },
    });

    if (result.isConfirmed) {
        await component.call('deleteChecklist', checklistId);
    }
};

window.confirmQcRecommendationDelete = async (component, recommendationId) => {
    const isDarkMode = document.documentElement.classList.contains('dark')
        || document.body.classList.contains('dark');
    const result = await Swal.fire({
        icon: 'warning',
        title: 'Hapus rekomendasi QC?',
        text: 'Aturan ini tidak akan digunakan lagi untuk pemeriksaan berikutnya.',
        showCancelButton: true,
        confirmButtonText: 'Ya, hapus',
        cancelButtonText: 'Batal',
        reverseButtons: true,
        customClass: {
            popup: isDarkMode ? 'buyback-swal-popup buyback-swal-popup-dark' : 'buyback-swal-popup',
            title: 'buyback-swal-title',
            htmlContainer: 'buyback-swal-content',
            confirmButton: 'buyback-swal-confirm',
            cancelButton: 'buyback-swal-cancel',
        },
    });

    if (result.isConfirmed) {
        await component.call('deleteRecommendation', recommendationId);
    }
};

window.confirmQcInspectionSave = async (component) => {
    if (window.qcInspectionSavePending) {
        return;
    }

    window.qcInspectionSavePending = true;

    try {
        const preparation = await component.call('saveInspection');

        if (! preparation) {
            return;
        }

        const isDarkMode = document.documentElement.classList.contains('dark')
            || document.body.classList.contains('dark');
        const recommendationScore = preparation.recommendationScore;
        const scoreLabel = recommendationScore === null
            ? 'Belum dihitung'
            : `${new Intl.NumberFormat('id-ID', {
                maximumFractionDigits: 2,
            }).format(recommendationScore)} / 100`;
        const recommendationLabel = preparation.recommendationLabel?.trim();
        const recommendationText = preparation.recommendationText?.trim();
        const recommendationHasSeparateText = recommendationText
            && recommendationText.toLocaleLowerCase('id-ID')
                !== (recommendationLabel || recommendationText).toLocaleLowerCase('id-ID');
        const recommendationNote = preparation.recommendationLabel || preparation.recommendationText
            ? `<div style="display:flex;align-items:center;justify-content:center;gap:6px;width:100%;margin:10px auto 0;padding:0;font-size:14px;line-height:1.45;text-align:center;overflow-wrap:anywhere;">
                <span aria-hidden="true" style="flex:0 0 auto;color:#d97706;font-size:13px;line-height:1;">★</span>
                <span class="buyback-swal-recommendation" style="text-align:center;">${escapeHtml(recommendationLabel || recommendationText)}${recommendationHasSeparateText ? `<small style="display:block">${escapeHtml(recommendationText)}</small>` : ''}</span>
            </div>`
            : '';
        const result = await Swal.fire({
            icon: 'question',
            title: 'Konfirmasi hasil pemeriksaan',
            html: `<p>Skor akhir</p><strong>${scoreLabel}</strong>${recommendationNote}`,
            showCloseButton: true,
            showDenyButton: true,
            confirmButtonText: 'Lolos',
            denyButtonText: 'Tidak Lolos',
            customClass: {
                popup: isDarkMode ? 'buyback-swal-popup buyback-swal-popup-dark' : 'buyback-swal-popup',
                title: 'buyback-swal-title',
                htmlContainer: 'buyback-swal-content',
                confirmButton: 'buyback-swal-confirm',
                denyButton: 'buyback-swal-deny',
            },
        });

        if (result.isConfirmed || result.isDenied) {
            await component.call(
                'saveInspection',
                result.isConfirmed ? 'approved' : 'rejected',
                recommendationScore,
            );
        }
    } finally {
        window.qcInspectionSavePending = false;
    }
};

const escapeHtml = (value) => {
    const element = document.createElement('span');
    element.textContent = value;

    return element.innerHTML;
};

const registerSweetAlertListener = () => {
    if (! window.Livewire || window.sweetAlertListenerRegistered) {
        return false;
    }

    window.sweetAlertListenerRegistered = true;

    const showAlert = ({ icon, title, text }) => {
        const isDarkMode = document.documentElement.classList.contains('dark')
            || document.body.classList.contains('dark');

        Swal.fire({
            icon,
            title,
            text,
            confirmButtonText: 'Mengerti',
            customClass: {
                popup: isDarkMode ? 'buyback-swal-popup buyback-swal-popup-dark' : 'buyback-swal-popup',
                title: 'buyback-swal-title',
                htmlContainer: 'buyback-swal-content',
                confirmButton: 'buyback-swal-confirm',
            },
        });
    };

    window.Livewire.on('sweet-alert', showAlert);

    if (window.pendingSweetAlert) {
        showAlert(window.pendingSweetAlert);
        window.pendingSweetAlert = null;
    }

    return true;
};

if (! registerSweetAlertListener()) {
    document.addEventListener('livewire:init', registerSweetAlertListener, { once: true });
}
