/* ========================================
   POODINEH SCHOOL
   Landing Page Interactions
   ======================================== */

document.addEventListener("DOMContentLoaded", function () {
    const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

    /* انتخاب نقش ورود */
    const roleCards = document.querySelectorAll(".role-card");
    const selectedRole = document.getElementById("selectedRole");

    function selectRole(card) {
        roleCards.forEach(function (item) {
            const isSelected = item === card;
            item.classList.toggle("active", isSelected);
            if (isSelected) {
                item.setAttribute("aria-current", "true");
            } else {
                item.removeAttribute("aria-current");
            }
        });

        const href = card.getAttribute("href");
        if (selectedRole && href) {
            const role = new URL(href, window.location.href).searchParams.get("role");
            if (role) selectedRole.value = role;
        }
    }

    roleCards.forEach(function (card) {
        card.addEventListener("click", function (event) {
            event.preventDefault();
            selectRole(card);
        });
    });

    const initiallySelectedRole = document.querySelector(".role-card.active") || roleCards[0];
    if (initiallySelectedRole) selectRole(initiallySelectedRole);

    /* تغییر پوسته با حفظ انتخاب کاربر */
    const themeToggle = document.getElementById("themeToggle");

    function syncThemeToggle() {
        if (!themeToggle) return;
        const isDark = document.body.classList.contains("dark-mode");

        // Keep credential fields legible even when legacy high-priority
        // stylesheet rules from the landing design are present.
        document.querySelectorAll(".hero-login .login-form input").forEach(function (input) {
            input.style.setProperty(
                "background-color",
                isDark ? "#11101b" : "rgba(255, 255, 255, .94)",
                "important"
            );
            input.style.setProperty(
                "color",
                isDark ? "#f0edff" : "#30264f",
                "important"
            );
            input.style.setProperty(
                "border-color",
                isDark ? "#38324f" : "rgba(155, 143, 207, .24)",
                "important"
            );
        });

        themeToggle.textContent = isDark ? "☀" : "☾";
        themeToggle.setAttribute("aria-pressed", String(isDark));
        themeToggle.setAttribute(
            "aria-label",
            isDark ? "فعال کردن حالت روشن" : "فعال کردن حالت تیره"
        );
    }

    if (themeToggle) {
        try {
            const savedTheme = window.localStorage.getItem("poodineh-theme");
            if (savedTheme === "dark") {
                document.body.classList.add("dark-mode");
            } else if (savedTheme === "light") {
                document.body.classList.remove("dark-mode");
            }
        } catch (error) {
            // Theme remains usable when browser storage is unavailable.
        }

        syncThemeToggle();

        themeToggle.addEventListener("click", function () {
            const isDark = document.body.classList.toggle("dark-mode");
            try {
                window.localStorage.setItem("poodineh-theme", isDark ? "dark" : "light");
            } catch (error) {
                // Do not block theme switching if storage is disabled.
            }
            syncThemeToggle();
        });

        // Re-sync when another site script or restored theme state changes
        // the body class, so the control and credential surfaces cannot drift.
        if ("MutationObserver" in window) {
            const themeObserver = new MutationObserver(syncThemeToggle);
            themeObserver.observe(document.body, {
                attributes: true,
                attributeFilter: ["class"]
            });
        }
    }

    /* پارالاکس بسیار ملایم؛ فقط اشاره‌گر دقیق و بدون کاهش حرکت */
    const heroIllustration = document.querySelector(".hero-illustration");
    const finePointer = window.matchMedia("(pointer: fine)").matches;

    if (heroIllustration && finePointer && !reduceMotion) {
        document.addEventListener("mousemove", function (event) {
            const x = (event.clientX / window.innerWidth - 0.5) * 8;
            const y = (event.clientY / window.innerHeight - 0.5) * 8;
            // Move the wrapper so the image's independent floating animation keeps its transform.
            heroIllustration.style.transform = "translate3d(" + x + "px, " + y + "px, 0)";
        });

        document.addEventListener("mouseleave", function () {
            heroIllustration.style.transform = "";
        });
    }

    /* نمایش بخش‌ها هنگام ورود به دید؛ بدون پنهان‌کردن محتوا در حالت کاهش حرکت */
    const animatedSections = document.querySelectorAll(
        ".feature-card, .section-heading, .about-section"
    );

    if (reduceMotion || !("IntersectionObserver" in window)) {
        animatedSections.forEach(function (section) {
            section.classList.add("is-visible");
        });
        return;
    }

    const observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (entry.isIntersecting) {
                entry.target.classList.add("is-visible");
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.15 });

    let featureIndex = 0;
    animatedSections.forEach(function (section) {
        section.classList.add("reveal");

        if (section.classList.contains("feature-card")) {
            section.style.transitionDelay = (Math.min(featureIndex, 3) * 70) + "ms";
            featureIndex += 1;
        }

        observer.observe(section);
    });
});
