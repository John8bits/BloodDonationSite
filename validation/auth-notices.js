document.addEventListener("DOMContentLoaded", function () {
    let logoutPending = false;
    let confirmationPending = false;

    if (window.blifeLoginSuccess === true) {
        const showLoginSuccess = function () {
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
        };
        if (document.body.classList.contains("blife-page-splash-pending")) {
            document.addEventListener("blife-page-ready", showLoginSuccess, { once: true });
        } else {
            showLoginSuccess();
        }
    }

    document.addEventListener("click", async function (event) {
        const link = event.target.closest("a[href]");
        if (!link) return;

        let targetUrl;
        try {
            targetUrl = new URL(link.href, window.location.href);
        } catch (_) {
            return;
        }

        if (targetUrl.origin !== window.location.origin ||
            !targetUrl.pathname.replace(/\\/g, "/").endsWith("/logout.php")) return;

        event.preventDefault();
        if (logoutPending || confirmationPending) return;
        confirmationPending = true;

        try {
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

            if (!confirmed) return;

            logoutPending = true;
            window.blifeAuthLoading?.show("Signing out...");
            const landingUrl = new URL("index.php", targetUrl.href);
            const response = await fetch(targetUrl.href, {
                method: "GET",
                credentials: "same-origin",
                cache: "no-store",
                headers: { "X-Requested-With": "XMLHttpRequest" }
            });
            const result = await response.json();
            const destination = new URL(result.redirect, targetUrl.href);
            if (!response.ok || result.success !== true || destination.origin !== landingUrl.origin || destination.pathname !== landingUrl.pathname) {
                throw new Error("logout_failed");
            }
            window.location.replace(destination.href);
        } catch (error) {
            logoutPending = false;
            window.blifeAuthLoading?.hide();
            if (window.Swal && typeof window.Swal.fire === "function") {
                window.Swal.fire({ icon: "error", title: "Could not sign out", text: "Please try again." });
            } else {
                window.alert("Could not sign out. Please try again.");
            }
        } finally {
            confirmationPending = false;
        }
    });
});

window.addEventListener("pageshow", function (event) {
    if (event.persisted) window.location.reload();
});
