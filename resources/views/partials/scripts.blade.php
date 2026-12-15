<script>
    document.addEventListener('DOMContentLoaded', function() {

        const sliders = {};

        window.changeSlide = function(roomId, direction) {

            const slides = document.querySelectorAll('.slide-' + roomId);

            if (!slides.length) return;

            if (!(roomId in sliders)) {
                sliders[roomId] = 0;
            }

            slides[sliders[roomId]].style.display = 'none';

            sliders[roomId] += direction;

            if (sliders[roomId] >= slides.length) {
                sliders[roomId] = 0;
            }

            if (sliders[roomId] < 0) {
                sliders[roomId] = slides.length - 1;
            }

            slides[sliders[roomId]].style.display = 'block';
        };

        if (window.location.search.length > 0) {

            const rooms = document.getElementById('rooms');

            if (rooms) {

                setTimeout(() => {

                    rooms.scrollIntoView({
                        behavior: 'smooth'
                    });

                }, 200);
            }
        }

        const sections = document.querySelectorAll("section[id]");
        const navLinks = document.querySelectorAll(".nav-link");

        function updateActiveNav() {

            let current = "";

            sections.forEach(section => {

                const sectionTop = section.offsetTop - 140;

                if (window.scrollY >= sectionTop) {
                    current = section.getAttribute("id");
                }
            });

            navLinks.forEach(link => {

                link.classList.remove("active");

                if (link.getAttribute("href") === `#${current}`) {
                    link.classList.add("active");
                }
            });
        }

        const navbar = document.querySelector('.navbar');

        function updateNavbar() {

            if (window.scrollY > 50) {
                navbar.classList.add('scrolled');
            } else {
                navbar.classList.remove('scrolled');
            }
        }

        const menuToggle = document.getElementById('menuToggle');
        const navWrapper = document.querySelector('.nav-wrapper');

        if (menuToggle) {

            menuToggle.addEventListener('click', () => {
                navWrapper.classList.toggle('active');
            });

            navLinks.forEach(link => {

                link.addEventListener('click', () => {
                    navWrapper.classList.remove('active');
                });
            });
        }

        window.addEventListener('scroll', () => {

            updateNavbar();
            updateActiveNav();

        });

        updateNavbar();
        updateActiveNav();

    });

    const mapModal = document.getElementById('mapModal');

    document
        .getElementById('openMapModal')
        .addEventListener('click', () => {

            mapModal.classList.add('active');

        });

    document
        .getElementById('closeMapModal')
        .addEventListener('click', () => {

            mapModal.classList.remove('active');

        });

    mapModal.addEventListener('click', (e) => {

        if (e.target === mapModal) {

            mapModal.classList.remove('active');

        }

    });
</script>