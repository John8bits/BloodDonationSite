document.addEventListener("DOMContentLoaded", function () {

    // Event sources
    const loginForm = document.getElementById("loginForm");
    const loginButton = document.getElementById("loginButton");

    const loginInput = document.getElementById("login");
    const passwordInput = document.getElementById("password");

    const loginMessage = document.getElementById("loginMessage");
    let loginPending = false;


    // Submit event
    async function handleLoginSubmit(event) {

        event.preventDefault();
        if (loginPending) return;
        loginPending = true;
        let navigating = false;

        loginButton.disabled = true;

        loginMessage.textContent = "";
        loginMessage.className = "form-message";

        try {
            // Keep the form busy while the server verifies credentials. Only a
            // confirmed login should display the transition overlay.
            const formData = new FormData(loginForm);

            // Send login data to PHP
            const response = await fetch(
                "login_process.php",
                {
                    method: "POST",
                    body: formData,
                    credentials: "same-origin",
                    cache: "no-store"
                }
            );


            const result = await response.json();

            if (result.success === true) {
                if (!response.ok || typeof result.redirect !== "string" || !result.redirect) {
                    throw new Error("dashboard_unavailable");
                }
                const dashboardUrl = new URL(result.redirect, window.location.href);
                if (dashboardUrl.origin !== window.location.origin ||
                    !/(?:\/admin|\/clinic|\/dashboard)\/dashboard\.php$/.test(dashboardUrl.pathname)) {
                    throw new Error("dashboard_unavailable");
                }
                window.blifeAuthLoading?.show("Signing in...");
                await new Promise(resolve => window.setTimeout(resolve, 800));
                window.location.replace(dashboardUrl.href);
                navigating = true;
                return;
            }

            if (result.validation) {
                if (result.errors.email) {

                    loginMessage.textContent =
                        result.errors.email;

                    loginMessage.className =
                        "form-message error-message";

                } else if (result.errors.password) {

                    loginMessage.textContent =
                        result.errors.password;

                    loginMessage.className =
                        "form-message error-message";
                }


                return;
            }

            loginMessage.textContent =
                result.message;

            loginMessage.className =
                "form-message error-message";


        } catch (error) {

            console.error("Login error:", error);


            loginMessage.textContent = error.message === "dashboard_unavailable"
                ? "Your dashboard is unavailable right now. Please try again."
                : "Something went wrong. Please try again.";

            loginMessage.className =
                "form-message error-message";


        } finally {
            if (!navigating) {
                loginButton.disabled = false;
                loginPending = false;
                window.blifeAuthLoading?.hide();
            }
        }
    }


    // Submit listener
    loginForm.addEventListener(
        "submit",
        handleLoginSubmit
    );

    window.addEventListener("pageshow", function (event) {
        if (event.persisted) {
            loginPending = false;
            loginButton.disabled = false;
            window.blifeAuthLoading?.hide();
        }
    });


    // Input events
    function handleLoginInput(event) {

        console.log(
            "Input event:",
            event.target.id
        );
    }


    loginInput.addEventListener(
        "input",
        handleLoginInput
    );


    passwordInput.addEventListener(
        "input",
        handleLoginInput
    );

    function handleLoginButtonClick() {

        console.log("Login button clicked.");
    }


    loginButton.addEventListener(
        "click",
        handleLoginButtonClick
    );

});
