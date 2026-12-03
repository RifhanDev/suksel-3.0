(function () {
    let reportSwal;

    function showReportAlert(options) {
        if (window.Swal && typeof window.Swal.fire === 'function') {
            if (!reportSwal && typeof window.Swal.mixin === 'function') {
                reportSwal = window.Swal.mixin({
                    buttonsStyling: false,
                    heightAuto: false,
                    scrollbarPadding: false,
                    showClass: {
                        popup: 'fpx-report-fade-in',
                        backdrop: 'fpx-report-backdrop-in',
                    },
                    hideClass: {
                        popup: 'fpx-report-fade-out',
                        backdrop: 'fpx-report-backdrop-out',
                    },
                    customClass: {
                        container: 'fpx-report-swal-container',
                        popup: 'fpx-report-swal',
                        confirmButton: 'fpx-report-swal-button',
                    },
                });
            }

            const titles = {
                info: 'Makluman',
                error: 'Ralat',
                success: 'Berjaya!',
                warning: 'Perhatian',
            };
            const dialog = reportSwal || window.Swal;

            return dialog.fire(Object.assign({
                title: titles[options.icon] || 'Makluman',
                buttonsStyling: false,
                heightAuto: false,
                scrollbarPadding: false,
                confirmButtonText: 'OK',
                customClass: {
                    container: 'fpx-report-swal-container',
                    popup: 'fpx-report-swal',
                    confirmButton: 'fpx-report-swal-button',
                },
            }, options));
        }

        window.alert(options.text || options.title || 'Laporan gagal dijana. Sila cuba lagi.');
        return Promise.resolve();
    }

    function makeDownloadToken() {
        if (window.crypto && window.crypto.randomUUID) {
            return window.crypto.randomUUID();
        }

        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (character) {
            const random = Math.random() * 16 | 0;
            return (character === 'x' ? random : (random & 0x3 | 0x8)).toString(16);
        });
    }

    function resetButton(button) {
        button.disabled = false;
        button.querySelector('.fpx-report-button-label').classList.remove('d-none');
        button.querySelector('.fpx-report-loading').classList.add('d-none');
    }

    function bindReportForms() {
        document.querySelectorAll('.fpx-report-form').forEach(function (form) {
            form.addEventListener('submit', async function (event) {
                event.preventDefault();

                const button = form.querySelector('.fpx-report-button');
                if (button.disabled) return;

                const token = makeDownloadToken();
                const cookieName = 'fpx_report_ready_' + token.replace(/-/g, '');
                const notice = document.getElementById('fpx-report-success');
                notice.classList.add('d-none');
                button.disabled = true;
                button.querySelector('.fpx-report-button-label').classList.add('d-none');
                button.querySelector('.fpx-report-loading').classList.remove('d-none');

                try {
                    const selection = new URLSearchParams(new FormData(form));
                    selection.delete('download_token');

                    const response = await fetch(form.dataset.checkUrl + '?' + selection.toString(), {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        credentials: 'same-origin',
                    });

                    let result;
                    try {
                        result = await response.json();
                    } catch (parseError) {
                        throw new Error('Laporan gagal dijana. Sila cuba lagi.');
                    }

                    if (!response.ok) {
                        throw new Error(result.message || 'Laporan gagal dijana. Sila cuba lagi.');
                    }

                    if (!result.has_data) {
                        resetButton(button);
                        await showReportAlert({
                            icon: 'info',
                            text: 'Tiada data untuk julat yang dipilih',
                            confirmButtonText: 'Tutup',
                        });
                        return;
                    }

                    const downloadUrl = new URL(form.action, window.location.origin);
                    selection.set('download_token', token);
                    downloadUrl.search = selection.toString();

                    const startedAt = Date.now();
                    const poll = window.setInterval(function () {
                        const ready = document.cookie.split('; ').some(function (entry) {
                            return entry.startsWith(cookieName + '=');
                        });

                        if (ready) {
                            window.clearInterval(poll);
                            document.cookie = cookieName + '=; Max-Age=0; path=/; SameSite=Lax';
                            resetButton(button);
                            notice.textContent = 'Laporan berjaya dijana dan muat turun telah dimulakan.';
                            notice.classList.remove('alert-danger');
                            notice.classList.add('alert-success');
                            notice.classList.remove('d-none');
                        } else if (Date.now() - startedAt > 600000) {
                            window.clearInterval(poll);
                            resetButton(button);
                            showReportAlert({
                                icon: 'error',
                                text: 'Laporan gagal dijana. Sila cuba lagi.',
                                confirmButtonText: 'Tutup',
                            });
                        }
                    }, 500);

                    window.location.assign(downloadUrl.toString());
                } catch (error) {
                    resetButton(button);
                    showReportAlert({
                        icon: 'error',
                        text: error.message || 'Laporan gagal dijana. Sila cuba lagi.',
                        confirmButtonText: 'Tutup',
                    });
                }
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bindReportForms);
    } else {
        bindReportForms();
    }
})();
