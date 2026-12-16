<div class="companion-row" style="border:1px solid #E3E2DC;border-radius:10px;padding:12px;margin-top:10px;">
    @if (! empty($row['id']))
        <input type="hidden" name="companions[{{ $index }}][id]" value="{{ $row['id'] }}">
    @endif
    <div class="grid">
        <div>
            <label>Họ tên <span class="req">*</span></label>
            <input type="text" name="companions[{{ $index }}][full_name]" class="form-control" value="{{ $row['full_name'] ?? '' }}">
        </div>
        <div>
            <label>Ngày sinh <span class="req">*</span></label>
            <input type="date" name="companions[{{ $index }}][date_of_birth]" class="form-control" value="{{ $row['date_of_birth'] ?? '' }}">
        </div>
        <div>
            <label>Loại giấy tờ</label>
            <select name="companions[{{ $index }}][document_type]" class="form-control">
                <option value="">Không có giấy tờ</option>
                @foreach ($types as $value => $label)
                    <option value="{{ $value }}" @selected(($row['document_type'] ?? null) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label>Số giấy tờ</label>
            <input type="text" name="companions[{{ $index }}][document_number]" class="form-control" value="" autocomplete="off"
                   placeholder="{{ ! empty($row['masked']) ? 'Đang lưu '.$row['masked'].' - để trống nếu không đổi' : '' }}">
        </div>
        <div>
            <label>Quốc tịch <span class="req">*</span></label>
            <input type="text" name="companions[{{ $index }}][nationality]" class="form-control" value="{{ $row['nationality'] ?? '' }}">
        </div>
        <div style="display:flex;align-items:flex-end;">
            <button type="button" class="btn btn-light" onclick="removeCompanion(this)" style="color:#8A2722;"><i class="fa-solid fa-trash"></i> Xoá</button>
        </div>
    </div>
</div>
