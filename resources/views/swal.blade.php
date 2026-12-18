@once
@php
    $feedback = session('warning') ? ['warning', 'Pembayaran tersimpan', session('warning')]
        : (session('error') ? ['error', 'Proses gagal', session('error')]
        : ($errors->any() ? ['error', 'Periksa isian', $errors->first()]
        : (session('success') ? ['success', 'Berhasil', session('success')] : null)));
@endphp
@if($feedback)
<script>
    Swal.fire({icon: @js($feedback[0]), titleText: @js($feedback[1]), text: @js($feedback[2])});
</script>
@endif
<script>
document.addEventListener('submit', async event => {
    const form = event.target;
    if (!form.matches('form[data-confirm]')) return;
    event.preventDefault();
    if (form.dataset.busy) return;
    form.dataset.busy = '1';
    const result = await Swal.fire({
        titleText: form.dataset.confirm, text: form.dataset.detail, icon: 'question',
        showCancelButton: true, confirmButtonText: form.dataset.approve || 'Ya, simpan', cancelButtonText: 'Batal'
    });
    if (!result.isConfirmed) {
        delete form.dataset.busy;
        return;
    }
    Swal.fire({titleText: form.dataset.progress || 'Sedang menyimpan…', allowEscapeKey: false, allowOutsideClick: false,
        showConfirmButton: false, didOpen: () => Swal.showLoading()});
    HTMLFormElement.prototype.submit.call(form);
});
window.addEventListener('pageshow', event => {
    if (event.persisted && document.querySelector('form[data-confirm][data-busy]')) {
        location.reload();
    }
});
</script>
@endonce
