<section class="hero">

    <div class="hero-inner">

        <div class="hero-grid">

            <div class="hero-content">

                <h1>
                    {{ $hotelSetting->hero_title ?? 'Trải nghiệm nghỉ dưỡng đẳng cấp' }}
                </h1>

                <p class="hero-description">
                    {{ $hotelSetting->hero_description ?? 'Tận hưởng không gian sang trọng, phòng nghỉ hiện đại và dịch vụ cao cấp với trải nghiệm nghỉ dưỡng hoàn hảo.' }}
                </p>

                <div class="hero-location">

                    <div class="location-item" id="openMapModal">

                        <i class="fa-solid fa-location-dot"></i>

                        <span>
                            {{ $hotelSetting->hotel_address ?? 'Trung tâm thành phố' }}
                        </span>

                    </div>

                    <div class="location-item">
                        <i class="fa-solid fa-city"></i>
                        <span>Ngay trung tâm thành phố</span>
                    </div>

                </div>

                <div class="hero-actions">

                    <a href="#rooms" class="btn btn-white">
                        <i class="fa-solid fa-bed"></i>
                        Khám phá phòng
                    </a>

                    @guest
                    <a
                        href="{{ route('login') }}"
                        class="btn btn-outline">

                        <i class="fa-solid fa-right-to-bracket"></i>
                        Đăng nhập đặt phòng
                    </a>
                    @endguest

                </div>

                <div class="hero-stats">

                    <div class="stat-chip">
                        <strong>{{ $roomCount }}+</strong>
                        <span>Phòng cao cấp</span>
                    </div>

                </div>

            </div>

            <div class="hero-card-wrapper">

                <div class="hero-card highlights-card">

                    <div class="card-header">

                        <div>
                            <h3>Điểm nổi bật</h3>

                            <p>
                                Những giá trị giúp khách hàng tin tưởng
                            </p>
                        </div>

                    </div>

                    <div class="card-list">

                        <div class="card-item">

                            <div class="item-icon">
                                <i class="fa-solid fa-bolt"></i>
                            </div>

                            <div>
                                <strong>Đặt phòng siêu nhanh</strong>

                                <span>
                                    Tìm và đặt phòng chỉ trong vài giây
                                </span>
                            </div>

                        </div>

                        <div class="card-item">

                            <div class="item-icon">
                                <i class="fa-solid fa-image"></i>
                            </div>

                            <div>
                                <strong>Ảnh phòng thực tế</strong>

                                <span>
                                    Hình ảnh rõ nét và chân thực
                                </span>
                            </div>

                        </div>

                        <div class="card-item">

                            <div class="item-icon">
                                <i class="fa-solid fa-shield-heart"></i>
                            </div>

                            <div>
                                <strong>Giá minh bạch</strong>

                                <span>
                                    Không phát sinh chi phí ẩn
                                </span>
                            </div>

                        </div>

                        <div class="card-item">

                            <div class="item-icon">
                                <i class="fa-solid fa-wifi"></i>
                            </div>

                            <div>
                                <strong>Wifi miễn phí</strong>

                                <span>
                                    Internet tốc độ cao toàn khách sạn
                                </span>
                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>

</section>
<div class="map-modal" id="mapModal">

    <div class="map-modal-content">

        <button class="close-map" id="closeMapModal">
            <i class="fa-solid fa-xmark"></i>
        </button>

        <div class="map-frame">

            @if ($mapUrl = $hotelSetting->mapEmbedUrl())
                        <iframe src="{{ $mapUrl }}" width="100%" height="100%" style="border:0;min-height:320px;" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
                    @else
                        <p style="padding:24px;text-align:center;color:#5A626E;">Khách sạn chưa cấu hình bản đồ.</p>
                    @endif

        </div>

    </div>

</div>