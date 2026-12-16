<div class="search-box {{ $boxClass ?? '' }}">

    <div class="search-head {{ $headClass ?? '' }}">

        <div>
            <span class="search-subtitle">
                Tìm kiếm nhanh
            </span>

            <h2 class="{{ $titleClass ?? '' }}">
                Tìm phòng phù hợp
            </h2>
        </div>

    </div>

    <form method="GET" action="{{ route('rooms.index') }}">

        <div class="search-grid">

            <div class="field">
                <label>Ngày nhận phòng</label>
                <input type="date" name="check_in" min="{{ now()->toDateString() }}" value="{{ old('check_in', request('check_in')) }}">
            </div>

            <div class="field">
                <label>Ngày trả phòng</label>
                <input type="date" name="check_out" min="{{ now()->addDay()->toDateString() }}" value="{{ old('check_out', request('check_out')) }}">
            </div>

            <div class="field">
                <label>
                    <i class="fa-solid fa-bed"></i>
                    Tên phòng
                </label>

                <input
                    type="text"
                    name="keyword"
                    placeholder="Ví dụ: Deluxe Room..."
                    value="{{ old('keyword', request('keyword')) }}">
            </div>

            <div class="field">

                <label>
                    <i class="fa-solid fa-money-bill-wave"></i>
                    Giá phòng
                </label>

                <select name="price">

                    <option value="">
                        Tất cả mức giá
                    </option>

                    <option
                        value="low"
                        {{ request('price') == 'low' ? 'selected' : '' }}>
                        Dưới 500k
                    </option>

                    <option
                        value="medium"
                        {{ request('price') == 'medium' ? 'selected' : '' }}>
                        500k - 1 triệu
                    </option>

                    <option
                        value="high"
                        {{ request('price') == 'high' ? 'selected' : '' }}>
                        Trên 1 triệu
                    </option>

                </select>

            </div>

            <div class="field">

                <label>
                    <i class="fa-solid fa-user-group"></i>
                    Số lượng khách
                </label>

                <input
                    type="number"
                    name="guests"
                    min="1"
                    @isset($maxCapacity) max="{{ $maxCapacity }}" @endisset
                    placeholder="Ví dụ: 2"
                    value="{{ old('guests', request('guests')) }}">

            </div>

            <div class="field">

                <label>
                    <i class="fa-solid fa-circle-check"></i>
                    Trạng thái
                </label>

                <select name="status">

                    <option value="">
                        Tất cả
                    </option>

                    <option
                        value="available"
                        {{ request('status') == 'available' ? 'selected' : '' }}>
                        Còn trống
                    </option>

                </select>

            </div>

            <div class="field">

                <label>
                    <i class="fa-solid fa-arrow-up-wide-short"></i>
                    Sắp xếp giá
                </label>

                <select name="sort_price">

                    <option value="">
                        Mặc định
                    </option>

                    <option
                        value="asc"
                        {{ request('sort_price') == 'asc' ? 'selected' : '' }}>
                        Giá thấp → cao
                    </option>

                    <option
                        value="desc"
                        {{ request('sort_price') == 'desc' ? 'selected' : '' }}>
                        Giá cao → thấp
                    </option>

                </select>

            </div>

            <div class="field">

                <label>
                    <i class="fa-solid fa-clock"></i>
                    Sắp xếp
                </label>

                <select name="sort_time">

                    <option
                        value="latest"
                        {{ request('sort_time') == 'latest' ? 'selected' : '' }}>
                        Mới nhất
                    </option>

                    <option
                        value="oldest"
                        {{ request('sort_time') == 'oldest' ? 'selected' : '' }}>
                        Cũ nhất
                    </option>

                </select>

            </div>

            <div class="field search-btn-wrap">

                <label>&nbsp;</label>

                <button
                    type="submit"
                    class="search-btn">

                    <i class="fa-solid fa-magnifying-glass"></i>
                    Tìm kiếm

                </button>

            </div>

        </div>

    </form>

</div>
