document.addEventListener("DOMContentLoaded", function () {
    const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    const roleCards = document.querySelectorAll(".role-card");
    const selectedRole = document.getElementById("selectedRole");

    function selectRole(card) {
        roleCards.forEach(function (item) {
            const active = item === card;
            item.classList.toggle("active", active);
            if (active) item.setAttribute("aria-current", "true");
            else item.removeAttribute("aria-current");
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

    // Fetch the login page's session-bound CSRF token before posting the homepage form.
    const homepageLoginForm = document.querySelector(".hero-login .login-form");
    if (homepageLoginForm && selectedRole) {
        homepageLoginForm.addEventListener("submit", function (event) {
            event.preventDefault();
            const role = selectedRole.value;
            if (["student", "teacher", "parent", "admin"].indexOf(role) === -1) {
                showLoginError("نقش انتخاب‌شده معتبر نیست.");
                return;
            }
            const button = homepageLoginForm.querySelector('button[type="submit"]');
            if (button) button.disabled = true;

            fetch("login.php?role=" + encodeURIComponent(role), {
                method: "GET",
                credentials: "same-origin",
                cache: "no-store",
                headers: { "Accept": "text/html" }
            }).then(function (response) {
                if (!response.ok) throw new Error("Login page request failed");
                return response.text();
            }).then(function (html) {
                const loginDoc = new DOMParser().parseFromString(html, "text/html");
                const tokenInput = loginDoc.querySelector('input[name="csrf_token"]');
                const token = tokenInput && tokenInput.value;
                if (!token) throw new Error("CSRF token not found");

                let hiddenToken = homepageLoginForm.querySelector('input[name="csrf_token"]');
                if (!hiddenToken) {
                    hiddenToken = document.createElement("input");
                    hiddenToken.type = "hidden";
                    hiddenToken.name = "csrf_token";
                    homepageLoginForm.appendChild(hiddenToken);
                }
                hiddenToken.value = token;
                homepageLoginForm.action = "login.php?role=" + encodeURIComponent(role);
                homepageLoginForm.submit();
            }).catch(function () {
                if (button) button.disabled = false;
                showLoginError("دریافت توکن ورود ناموفق بود. صفحه را تازه‌سازی و دوباره تلاش کنید.");
            });
        });
    }

    function showLoginError(message) {
        if (!homepageLoginForm) return;
        let box = homepageLoginForm.querySelector(".homepage-login-error");
        if (!box) {
            box = document.createElement("div");
            box.className = "login-error homepage-login-error";
            box.setAttribute("role", "alert");
            homepageLoginForm.insertBefore(box, homepageLoginForm.firstChild);
        }
        box.textContent = message;
    }

    const themeToggle = document.getElementById("themeToggle");
    function syncThemeToggle() {
        if (!themeToggle) return;
        const dark = document.body.classList.contains("dark-mode");
        themeToggle.textContent = dark ? "☀" : "☾";
        themeToggle.setAttribute("aria-pressed", String(dark));
        themeToggle.setAttribute("aria-label", dark ? "فعال کردن حالت روشن" : "فعال کردن حالت تیره");
    }
    if (themeToggle) {
        try {
            const saved = window.localStorage.getItem("poodineh-theme");
            if (saved === "dark") document.body.classList.add("dark-mode");
            else if (saved === "light") document.body.classList.remove("dark-mode");
        } catch (error) {}
        syncThemeToggle();
        themeToggle.addEventListener("click", function () {
            const dark = document.body.classList.toggle("dark-mode");
            try { window.localStorage.setItem("poodineh-theme", dark ? "dark" : "light"); } catch (error) {}
            syncThemeToggle();
        });
    }

    const hero = document.querySelector(".hero-illustration");
    const finePointer = window.matchMedia("(pointer: fine)").matches;
    if (hero && finePointer && !reduceMotion) {
        document.addEventListener("mousemove", function (event) {
            const x = (event.clientX / window.innerWidth - 0.5) * 8;
            const y = (event.clientY / window.innerHeight - 0.5) * 8;
            hero.style.transform = "translate3d(" + x + "px, " + y + "px, 0)";
        });
        document.addEventListener("mouseleave", function () { hero.style.transform = ""; });
    }

    const sections = document.querySelectorAll(".feature-card, .section-heading, .about-section");
    if (reduceMotion || !("IntersectionObserver" in window)) {
        sections.forEach(function (section) { section.classList.add("is-visible"); });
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
    let index = 0;
    sections.forEach(function (section) {
        section.classList.add("reveal");
        if (section.classList.contains("feature-card")) {
            section.style.transitionDelay = (Math.min(index, 3) * 70) + "ms";
            index += 1;
        }
        observer.observe(section);
    });
});
