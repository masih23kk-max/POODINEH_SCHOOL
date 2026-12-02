
/* ========================================
   POODINEH SCHOOL
   Landing Page Interactions
   ======================================== */

   document.addEventListener("DOMContentLoaded", function () {

    /* -------------------------------
       انتخاب نقش کاربر
    -------------------------------- */

    const roleCards = document.querySelectorAll(".role-card");
    const selectedRole = document.getElementById("selectedRole");

    roleCards.forEach(function (card) {

        card.addEventListener("click", function (event) {

            event.preventDefault();

            // حذف حالت فعال از همه نقش‌ها
            roleCards.forEach(function (item) {
                item.classList.remove("active");
            });

            // فعال کردن نقش انتخاب‌شده
            card.classList.add("active");

            // دریافت نقش از آدرس لینک
            const link = card.getAttribute("href");
            const role = new URL(link, window.location.href)
                .searchParams.get("role");

            // ثبت نقش انتخاب‌شده در فرم
            if (selectedRole && role) {
                selectedRole.value = role;
            }

        });

    });


    /* -------------------------------
       تغییر حالت روشن و تاریک
    -------------------------------- */

    const themeToggle = document.getElementById("themeToggle");

    if (themeToggle) {

        themeToggle.addEventListener("click", function () {

            document.body.classList.toggle("dark-mode");

            const darkModeEnabled =
                document.body.classList.contains("dark-mode");

            themeToggle.textContent =
                darkModeEnabled ? "☀" : "☾";

        });

    }


    /* -------------------------------
       حرکت پارالاکس تصویر
    -------------------------------- */

    const heroImage = document.querySelector(".hero-image");

    if (heroImage && window.matchMedia("(pointer: fine)").matches) {

        document.addEventListener("mousemove", function (event) {

            const x =
                (event.clientX / window.innerWidth - 0.5) * 10;

            const y =
                (event.clientY / window.innerHeight - 0.5) * 10;

            heroImage.style.transform =
                "translate(" + x + "px, " + y + "px)";

        });

        document.addEventListener("mouseleave", function () {

            heroImage.style.transform = "translate(0, 0)";

        });

    }


    /* -------------------------------
       ورود نرم بخش‌ها هنگام اسکرول
    -------------------------------- */

    const animatedSections = document.querySelectorAll(
        ".feature-card, .section-heading, .about-section"
    );

    if ("IntersectionObserver" in window) {

        const observer = new IntersectionObserver(
            function (entries) {

                entries.forEach(function (entry) {

                    if (entry.isIntersecting) {

                        entry.target.classList.add("is-visible");

                        observer.unobserve(entry.target);

                    }

                });

            },
            {
                threshold: 0.15
            }
        );

        animatedSections.forEach(function (section, index) {

            section.classList.add("reveal");
        
            // ورود پلکانی کارت‌های امکانات
            if (section.classList.contains("feature-card")) {
        
                section.style.transitionDelay =
                    (index * 100) + "ms";
        
            }
        
            observer.observe(section);
        
        });
    }

});
