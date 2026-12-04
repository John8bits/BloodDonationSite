document.addEventListener("DOMContentLoaded", function () {
    if (window.blifeLoginSuccess === true) {
        if (window.Swal && typeof window.Swal.fire === "function") {
            window.Swal.fire({
                icon: "success",
                title: "Login successful!",
                confirmButtonText: "OK",
                allowOutsideClick: false,
                allowEscapeKey: false
            });
        } else {
            window.alert("Login successful!");
        }
    }

    document.addEventListener("click", async function (event) {
        const link = event.target.closest("a[href]");
        if (!link || link.dataset.logoutConfirmed === "true") return;

        let targetUrl;
        try {
            targetUrl = new URL(link.href, window.location.href);
        } catch (_) {
            return;
        }

        if (!targetUrl.pathname.replace(/\\/g, "/").endsWith("/logout.php")) return;

        event.preventDefault();
        let confirmed = false;
        if (window.Swal && typeof window.Swal.fire === "function") {
            const result = await window.Swal.fire({
                icon: "question",
                title: "Sign out?",
                text: "Are you sure you want to sign out of BLife PH?",
                showCancelButton: true,
                confirmButtonText: "Sign Out",
                cancelButtonText: "Stay signed in",
                confirmButtonColor: "#c62828",
                reverseButtons: true,
                focusCancel: true
            });
            confirmed = result.isConfirmed;
        } else {
            confirmed = window.confirm("Are you sure you want to sign out of BLife PH?");
        }

        if (confirmed) {
            link.dataset.logoutConfirmed = "true";
            window.location.replace(targetUrl.href);
        }
    });
});

window.addEventListener("pageshow", function (event) {
    if (event.persisted) window.location.reload();
});
