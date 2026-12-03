/* Restore the saved site theme on the secure logout confirmation page. */
(function () {
    "use strict";
    try {
        var savedTheme = window.localStorage.getItem("poodineh-theme");
        if (savedTheme === "dark") {
            document.documentElement.classList.add("theme-dark");
            document.addEventListener("DOMContentLoaded", function () {
                document.body.classList.add("dark-mode");
            });
        } else if (savedTheme === "light") {
            document.documentElement.classList.remove("theme-dark");
        }
    } catch (error) {
        /* The page remains fully usable when storage is unavailable. */
    }
}());
