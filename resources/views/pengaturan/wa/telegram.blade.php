<div class="modal fade" id="editTelegram" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false"
    role="dialog" aria-labelledby="editTelegramTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable modal-dialog-centered modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="editTelegramTitle"><i class="fa fa-telegram"></i> Pengaturan Telegram</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="post" id="telegramForm">
                @csrf
                @method('patch')
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="telegram_untuk" class="form-label">Untuk</label>
                            <input type="text" class="form-control" id="telegram_untuk" disabled>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="notification_mode" class="form-label">Kirim notifikasi ke</label>
                            <select class="form-select" name="notification_mode" id="notification_mode" required>
                                @foreach (\App\Models\GroupWa::MODES as $value => $label)
                                <option value="{{$value}}">{{$label}}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="telegram_recent" class="form-label">Cari grup Telegram</label>
                            <div class="d-flex gap-2">
                                <div class="flex-grow-1">
                                    <select class="form-select" id="telegram_recent"></select>
                                </div>
                                <button type="button" class="btn btn-outline-primary" id="telegramSearch"><i class="fa fa-search"></i> Cari</button>
                            </div>
                            <small class="text-muted">Masukkan bot ke grup dan kirim satu pesan di grup, lalu tekan Cari.</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="telegram_chat_id" class="form-label">Chat ID grup</label>
                            <input type="text" class="form-control" name="telegram_chat_id" id="telegram_chat_id"
                                inputmode="numeric" placeholder="-1001234567890" autocomplete="off">
                            <small class="text-muted" id="telegram_hint"></small>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
