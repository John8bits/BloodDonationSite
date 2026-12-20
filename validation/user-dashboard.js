document.addEventListener("DOMContentLoaded", function () {
    const memberHeader = document.querySelector(".member-topbar");
    const memberNavToggle = document.getElementById("memberNavToggle");
    const memberNavigation = document.getElementById("memberMainNavigation");

    const settingsRoot = document.querySelector(".settings-card");
    if (settingsRoot) {
        const overview = settingsRoot.querySelector("[data-settings-overview]");
        const dialogs = new Map(Array.from(settingsRoot.querySelectorAll(".settings-category-modal")).map(function (dialog) {
            return [dialog.dataset.settingsCategory, dialog];
        }));
        const initialValues = new WeakMap();

        function editableValues(dialog) {
            return JSON.stringify(Array.from(dialog.querySelectorAll('form[data-settings-submit] input:not([type="hidden"]), form[data-settings-submit] select, form[data-settings-submit] textarea')).map(function (field) {
                return field.type === "checkbox" || field.type === "radio" ? field.checked : field.value;
            }));
        }

        function selectedSettingsCategory() {
            const section = new URL(window.location.href).searchParams.get("section");
            return dialogs.has(section) ? section : "overview";
        }

        function settingsUrl(category) {
            const url = new URL(window.location.href);
            if (category === "overview") url.searchParams.delete("section");
            else url.searchParams.set("section", category);
            return url;
        }

        function openSettingsDialog(category) {
            const dialog = dialogs.get(category);
            if (!dialog || dialog.open) return;
            initialValues.set(dialog, editableValues(dialog));
            dialog.showModal();
            document.body.classList.add("settings-modal-open");
        }

        function hasUnsavedSettings(dialog) {
            return editableValues(dialog) !== initialValues.get(dialog);
        }

        function confirmDiscard(dialog) {
            return !hasUnsavedSettings(dialog) || window.confirm("Discard your unsaved settings changes?");
        }

        function closeSettingsDialog(dialog) {
            if (!confirmDiscard(dialog)) return;
            dialog.close();
            if (window.history.state && window.history.state.blifeSettingsModal === dialog.dataset.settingsCategory) {
                window.history.back();
            } else {
                window.history.replaceState(null, "", settingsUrl("overview"));
            }
        }

        settingsRoot.addEventListener("click", function (event) {
            const link = event.target.closest("[data-settings-link]");
            if (!link || !settingsRoot.contains(link) || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            const category = link.dataset.settingsLink;
            if (!dialogs.has(category)) return;
            event.preventDefault();
            window.history.pushState({ blifeSettingsModal: category }, "", link.href);
            openSettingsDialog(category);
        });

        window.addEventListener("popstate", function () {
            const category = selectedSettingsCategory();
            const openDialog = settingsRoot.querySelector(".settings-category-modal[open]");
            if (openDialog && openDialog.dataset.settingsCategory !== category) {
                if (!confirmDiscard(openDialog)) {
                    window.history.pushState({ blifeSettingsModal: openDialog.dataset.settingsCategory }, "", settingsUrl(openDialog.dataset.settingsCategory));
                    return;
                }
                openDialog.close();
            }
            if (category !== "overview") openSettingsDialog(category);
        });

        dialogs.forEach(function (dialog, category) {
            dialog.querySelector("[data-settings-close]").addEventListener("click", function () {
                closeSettingsDialog(dialog);
            });
            dialog.addEventListener("cancel", function (event) {
                event.preventDefault();
                closeSettingsDialog(dialog);
            });
            dialog.addEventListener("click", function (event) {
                if (event.target !== dialog) return;
                event.stopImmediatePropagation();
                const bounds = dialog.getBoundingClientRect();
                if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) {
                    closeSettingsDialog(dialog);
                }
            }, true);
            dialog.addEventListener("close", function () {
                if (!settingsRoot.querySelector(".settings-category-modal[open]")) {
                    document.body.classList.remove("settings-modal-open");
                    const opener = overview.querySelector('[data-settings-link="' + category + '"]');
                    if (opener) opener.focus();
                }
            });
            dialog.querySelectorAll("form[data-settings-submit]").forEach(function (form) {
                form.addEventListener("submit", function () {
                    const button = form.querySelector('button[type="submit"]');
                    if (button) {
                        button.disabled = true;
                        button.textContent = "Saving...";
                    }
                });
            });
        });

        const initialCategory = selectedSettingsCategory();
        if (initialCategory !== "overview") openSettingsDialog(initialCategory);
    }

    const profileLocationForm = document.querySelector("[data-profile-location-form]");
    if (profileLocationForm) {
        const provinceSelect = profileLocationForm.querySelector("[data-profile-province]");
        const citySelect = profileLocationForm.querySelector("[data-profile-city]");
        const barangaySelect = profileLocationForm.querySelector("[data-profile-barangay]");
        const status = profileLocationForm.querySelector("[data-profile-location-status]");
        const api = profileLocationForm.dataset.locationApi;
        const currentCity = profileLocationForm.dataset.currentCity || "";
        const currentBarangay = profileLocationForm.dataset.currentBarangay || "";
        let profileLocationRequest = 0;

        function updateProfileLocationStatus() {
            const selectedBarangay = barangaySelect.options[barangaySelect.selectedIndex];
            if (selectedBarangay && selectedBarangay.textContent.includes("approximate city point")) {
                status.textContent = "No barangay map point is available here. The map will use the approximate city center.";
            } else {
                status.textContent = "Your profile location is private. Public map points are approximate.";
            }
        }

        function fillProfileLocationSelect(select, rows, placeholder, selectedValue) {
            select.replaceChildren(new Option(placeholder, ""));
            rows.forEach(function (row) {
                const isRecord = typeof row === "object";
                const name = isRecord ? row.name : row;
                if (!name) return;
                const label = isRecord && !row.has_map_point ? name + " (approximate city point)" : name;
                select.add(new Option(label, name));
            });
            select.disabled = rows.length === 0;
            if (selectedValue && Array.from(select.options).some(function (option) { return option.value === selectedValue; })) {
                select.value = selectedValue;
            }
        }

        async function loadProfileLocations(cityValue, barangayValue) {
            const requestId = ++profileLocationRequest;
            const province = provinceSelect.value;
            fillProfileLocationSelect(citySelect, [], province ? "Loading cities / municipalities…" : "Select a province first");
            fillProfileLocationSelect(barangaySelect, [], "Select a city / municipality first");
            if (!province) return;
            try {
                const cityUrl = new URL(api, window.location.href);
                cityUrl.searchParams.set("province", province);
                const cityResponse = await fetch(cityUrl, { headers: { Accept: "application/json" } });
                const cityPayload = await cityResponse.json();
                if (requestId !== profileLocationRequest || province !== provinceSelect.value) return;
                if (!cityResponse.ok || !cityPayload.success) throw new Error(cityPayload.error || "Could not load city / municipality choices.");
                fillProfileLocationSelect(citySelect, cityPayload.data.cities || [], "Select city / municipality", cityValue);
                if (!citySelect.value) return;
                const barangayUrl = new URL(api, window.location.href);
                barangayUrl.searchParams.set("province", province);
                barangayUrl.searchParams.set("city", citySelect.value);
                const barangayResponse = await fetch(barangayUrl, { headers: { Accept: "application/json" } });
                const barangayPayload = await barangayResponse.json();
                if (requestId !== profileLocationRequest || province !== provinceSelect.value || citySelect.value !== cityValue) return;
                if (!barangayResponse.ok || !barangayPayload.success) throw new Error(barangayPayload.error || "Could not load barangay choices.");
                fillProfileLocationSelect(barangaySelect, barangayPayload.data.barangays || [], "Select barangay (optional)", barangayValue);
                updateProfileLocationStatus();
            } catch (error) {
                if (requestId !== profileLocationRequest) return;
                fillProfileLocationSelect(citySelect, [], "Location list unavailable");
                fillProfileLocationSelect(barangaySelect, [], "Select a city / municipality first");
                status.textContent = error.message || "Could not load Philippine location choices.";
            }
        }

        provinceSelect.addEventListener("change", function () { loadProfileLocations("", ""); });
        citySelect.addEventListener("change", function () { loadProfileLocations(citySelect.value, ""); });
        barangaySelect.addEventListener("change", updateProfileLocationStatus);
        if (provinceSelect.value) loadProfileLocations(currentCity, currentBarangay);
    }

    const profileWizardForm = document.querySelector("[data-profile-wizard]");
    if (profileWizardForm) {
        const wizard = profileWizardForm.closest("[data-profile-onboarding]");
        const panels = Array.from(profileWizardForm.querySelectorAll("[data-profile-step]"));
        const backButton = wizard.querySelector("[data-profile-back]");
        const nextButton = profileWizardForm.querySelector("[data-profile-next]");
        const submitButton = profileWizardForm.querySelector("[data-profile-submit]");
        const errorMessage = profileWizardForm.querySelector("[data-profile-step-error]");
        const stepCount = wizard.querySelector("[data-profile-count]");
        const progress = wizard.querySelector("[data-profile-progress]");
        const progressFill = wizard.querySelector("[data-profile-progress-fill]");
        let currentStep = 0;
        let confirmationPending = false;
        let profileSubmitting = false;

        function showStep(index, focusHeading) {
            currentStep = index;
            panels.forEach(function (panel, panelIndex) { panel.hidden = panelIndex !== index; });
            stepCount.textContent = "Step " + (index + 1) + " of " + panels.length;
            progress.setAttribute("aria-valuemax", String(panels.length));
            progress.setAttribute("aria-valuenow", String(index + 1));
            progressFill.style.width = ((index + 1) / panels.length * 100) + "%";
            backButton.hidden = index === 0;
            nextButton.hidden = index === panels.length - 1;
            submitButton.hidden = index !== panels.length - 1;
            errorMessage.hidden = true;
            if (index === panels.length - 1) updateReview();
            if (focusHeading) {
                const input = panels[index].querySelector('input[type="text"], input[type="tel"]');
                if (input && window.matchMedia("(min-width: 700px)").matches) input.focus();
                else panels[index].querySelector("h2").focus();
            }
        }

        function updateReview() {
            const values = {
                fname: profileWizardForm.elements.fname.value.trim(),
                lname: profileWizardForm.elements.lname.value.trim(),
                phone: profileWizardForm.elements.phone.value.trim(),
                province: profileWizardForm.elements.province.value,
                municipality: profileWizardForm.elements.municipality.value,
                barangay: profileWizardForm.elements.barangay.value || "Not provided"
            };
            profileWizardForm.querySelectorAll("[data-profile-review]").forEach(function (item) {
                item.textContent = values[item.dataset.profileReview] || "";
            });
            const registeredBloodType = profileWizardForm.querySelector("[data-profile-registered-blood]");
            const missingBloodTypeChoice = profileWizardForm.querySelector('input[name="btype"]:checked');
            if (missingBloodTypeChoice) registeredBloodType.value = missingBloodTypeChoice.value;
        }

        function profileReviewEntries() {
            return [
                ["First name", profileWizardForm.elements.fname.value.trim()],
                ["Last name", profileWizardForm.elements.lname.value.trim()],
                ["Email address", profileWizardForm.querySelector("#onboardingEmail").value],
                ["Contact number", profileWizardForm.elements.phone.value.trim()],
                ["Province / Region", profileWizardForm.elements.province.value],
                ["City / Municipality", profileWizardForm.elements.municipality.value],
                ["Barangay", profileWizardForm.elements.barangay.value || "Not provided"],
                ["Blood type", profileWizardForm.querySelector("[data-profile-registered-blood]").value]
            ];
        }

        function validateStep(index, report) {
            const panel = panels[index];
            let message = "";
            const requiredFields = panel.querySelectorAll("[required]");
            if (requiredFields.length) {
                const field = requiredFields[0];
                if (field.disabled) {
                    message = "Please wait for the city choices to load, then choose your city or municipality.";
                } else if (field.type === "radio") {
                    if (!panel.querySelector('input[name="btype"]:checked')) message = "Please choose your blood type.";
                } else if (!field.value.trim()) {
                    const label = panel.querySelector("label[for]");
                    message = "Please enter or select your " + (label ? label.textContent.trim().toLowerCase() : "answer") + ".";
                } else if (!field.checkValidity()) {
                    message = field.validationMessage;
                }
                if (report !== false) field.setAttribute("aria-invalid", message ? "true" : "false");
            }
            if (report !== false) {
                errorMessage.textContent = message;
                errorMessage.hidden = !message;
                if (message && !requiredFields[0].disabled) requiredFields[0].focus();
            }
            return !message;
        }

        profileWizardForm.querySelectorAll("[required]").forEach(function (field) {
            function clearError() {
                field.removeAttribute("aria-invalid");
                errorMessage.hidden = true;
            }
            field.addEventListener("input", clearError);
            field.addEventListener("change", clearError);
        });
        backButton.addEventListener("click", function () { showStep(currentStep - 1, true); });
        nextButton.addEventListener("click", function () {
            if (validateStep(currentStep)) showStep(currentStep + 1, true);
        });
        profileWizardForm.addEventListener("submit", async function (event) {
            event.preventDefault();
            if (confirmationPending || profileSubmitting) return;
            if (currentStep !== panels.length - 1) {
                if (validateStep(currentStep)) showStep(currentStep + 1, true);
                return;
            }
            for (let index = 0; index < panels.length; index++) {
                if (!validateStep(index, false)) {
                    showStep(index, true);
                    validateStep(index);
                    return;
                }
            }
            updateReview();
            confirmationPending = true;
            submitButton.disabled = true;
            const entries = profileReviewEntries();
            try {
                let confirmed = false;
                if (window.Swal && typeof window.Swal.fire === "function") {
                    const summary = document.createElement("div");
                    summary.className = "profile-review-confirmation";
                    entries.forEach(function ([label, value]) {
                        const row = document.createElement("div");
                        const name = document.createElement("span");
                        const detail = document.createElement("strong");
                        name.textContent = label;
                        detail.textContent = value;
                        row.append(name, detail);
                        summary.append(row);
                    });
                    const result = await window.Swal.fire({
                        title: "Review your profile",
                        html: summary,
                        showCancelButton: true,
                        confirmButtonText: "Complete Profile",
                        cancelButtonText: "Go Back",
                        confirmButtonColor: "#C62828",
                        reverseButtons: true,
                        focusCancel: true
                    });
                    confirmed = result.isConfirmed;
                } else {
                    confirmed = window.confirm("Complete your profile with these details?\n\n" + entries.map(function ([label, value]) {
                        return label + ": " + value;
                    }).join("\n"));
                }
                if (confirmed) {
                    profileSubmitting = true;
                    profileWizardForm.submit();
                }
            } catch (error) {
                errorMessage.textContent = "Could not open the final confirmation. Please try again.";
                errorMessage.hidden = false;
            } finally {
                confirmationPending = false;
                if (!profileSubmitting) submitButton.disabled = false;
            }
        });
        profileWizardForm.noValidate = true;
        wizard.classList.add("is-enhanced");
        showStep(0, false);
    }

    document.querySelectorAll(".my-post-sections").forEach(function (tabContainer) {
        const tabs = Array.from(tabContainer.querySelectorAll("[data-my-post-tab]"));
        const panels = Array.from(tabContainer.querySelectorAll("[data-my-post-panel]"));

        function activateTab(tab, moveFocus) {
            const category = tab.dataset.myPostTab;
            tabs.forEach(function (item) {
                const isActive = item === tab;
                item.setAttribute("aria-selected", String(isActive));
                item.tabIndex = isActive ? 0 : -1;
            });
            panels.forEach(function (panel) {
                panel.hidden = panel.dataset.myPostPanel !== category;
            });
            if (moveFocus) {
                tab.focus();
            }
        }

        tabs.forEach(function (tab, index) {
            tab.addEventListener("click", function () {
                activateTab(tab, false);
            });
            tab.addEventListener("keydown", function (event) {
                let nextIndex = index;
                if (event.key === "ArrowRight") {
                    nextIndex = (index + 1) % tabs.length;
                } else if (event.key === "ArrowLeft") {
                    nextIndex = (index - 1 + tabs.length) % tabs.length;
                } else if (event.key === "Home") {
                    nextIndex = 0;
                } else if (event.key === "End") {
                    nextIndex = tabs.length - 1;
                } else {
                    return;
                }
                event.preventDefault();
                activateTab(tabs[nextIndex], true);
            });
        });
    });

    document.addEventListener("click", function (event) {
        document.querySelectorAll(".header-dropdown[open]").forEach(function (menu) {
            if (!menu.contains(event.target)) menu.removeAttribute("open");
        });
    });

    document.querySelectorAll("[data-modal-open]").forEach(function (button) {
        button.addEventListener("click", function () {
            const managementMenu = button.closest(".content-management-menu");
            if (managementMenu) {
                managementMenu.removeAttribute("open");
            }
            const modal = document.getElementById(button.dataset.modalOpen);
            if (modal instanceof HTMLDialogElement) {
                modal.showModal();
            }
        });
    });

    document.addEventListener("click", function (event) {
        document.querySelectorAll(".content-management-menu[open]").forEach(function (menu) {
            if (!menu.contains(event.target)) {
                menu.removeAttribute("open");
            }
        });
    });

    document.querySelectorAll(".dashboard-modal").forEach(function (modal) {
        const canClose = function () {
            if (!modal.classList.contains("settings-modal")) return true;
            const password = modal.querySelector('input[type="password"]');
            return !password || !password.value || window.confirm("Discard your unsaved settings changes?");
        };
        modal.querySelectorAll("[data-modal-close]").forEach(function (button) {
            button.addEventListener("click", function () {
                if (canClose()) modal.close();
            });
        });

        modal.addEventListener("click", function (event) {
            if (event.target === modal && canClose()) {
                modal.close();
            }
        });

        if (modal.classList.contains("settings-modal")) {
            modal.addEventListener("cancel", function (event) {
                if (!canClose()) event.preventDefault();
            });
        }
    });

    document.querySelectorAll("form[data-confirm-action]").forEach(function (form) {
        form.addEventListener("submit", function (event) {
            if (form.dataset.confirmed === "true") {
                delete form.dataset.confirmed;
                const submitButton = event.submitter;
                if (submitButton) submitButton.disabled = true;
                return;
            }
            event.preventDefault();
            const message = form.dataset.confirmAction || "Continue with this action?";
            const confirm = function () {
                form.dataset.confirmed = "true";
                form.requestSubmit();
            };
            if (form.closest(".settings-category-modal, .settings-modal")) {
                if (window.confirm(message)) confirm();
            } else if (window.Swal && typeof window.Swal.fire === "function") {
                window.Swal.fire({
                    title: message,
                    text: "Please confirm that you want to continue.",
                    icon: "warning",
                    showCancelButton: true,
                    confirmButtonText: "Continue",
                    cancelButtonText: "Cancel",
                    confirmButtonColor: "#b42332",
                    reverseButtons: true,
                    focusCancel: true
                }).then(function (result) { if (result.isConfirmed) confirm(); });
            } else if (window.confirm(message)) {
                confirm();
            }
        });
    });

    document.querySelectorAll("[data-disclosure-toggle]").forEach(function (button) {
        button.addEventListener("click", function () {
            const target = document.getElementById(button.dataset.disclosureToggle);
            if (!target) {
                return;
            }

            target.hidden = !target.hidden;
            document.querySelectorAll("[data-disclosure-toggle]").forEach(function (toggle) {
                if (toggle.dataset.disclosureToggle === target.id) {
                    toggle.setAttribute("aria-expanded", String(!target.hidden));
                }
            });
        });
    });

    document.querySelectorAll(".community-feed-card [data-comment-compose]").forEach(function (button) {
        button.addEventListener("click", function () {
            const card = button.closest(".community-feed-card");
            const form = document.getElementById(button.getAttribute("aria-controls"));
            if (!card || !form) return;
            const comments = card.querySelector(".post-comments");
            if (comments) comments.hidden = false;
            form.hidden = false;
            button.setAttribute("aria-expanded", "true");
            form.querySelector('input[name="comment"]')?.focus();
        });
    });

    document.querySelectorAll(".community-feed-card .comment-form").forEach(function (form) {
        form.addEventListener("submit", async function (event) {
            if (!window.fetch) return;
            event.preventDefault();
            if (form.dataset.submitting === "true") return;
            const card = form.closest(".community-feed-card");
            const input = form.querySelector('input[name="comment"]');
            const submitButton = form.querySelector('button[type="submit"]');
            if (!card || !input || !submitButton || !input.value.trim()) return;
            const data = new FormData(form);
            data.set("async", "1");
            form.dataset.submitting = "true";
            submitButton.disabled = true;
            try {
                const response = await fetch(form.action, {
                    method: "POST",
                    body: data,
                    credentials: "same-origin",
                    headers: { Accept: "application/json" }
                });
                if (!response.headers.get("Content-Type")?.includes("application/json")) {
                    if (response.redirected) {
                        window.location.assign(response.url);
                        return;
                    }
                    throw new Error("The comment could not be added. Please try again.");
                }
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.error || "The comment could not be added. Please try again.");
                }

                const comments = card.querySelector(".post-comments");
                const name = result.comment.author_name;
                const initials = name.trim().split(/\s+/, 2).map(function (part) { return Array.from(part)[0] || ""; }).join("").toUpperCase();
                const comment = document.createElement("div");
                comment.className = "comment";
                const avatar = document.createElement("span");
                avatar.className = "avatar avatar-small";
                avatar.textContent = initials || "BL";
                const details = document.createElement("div");
                const authorLine = document.createElement("div");
                authorLine.className = "comment-author-line";
                const author = document.createElement("strong");
                author.textContent = name;
                const you = document.createElement("span");
                you.className = "comment-author-you";
                you.textContent = "You";
                const message = document.createElement("p");
                message.textContent = result.comment.message;
                authorLine.append(author, you);
                details.append(authorLine, message);
                comment.append(avatar, details);
                comments.insertBefore(comment, form);
                comments.hidden = false;

                const badge = card.querySelector("[data-comment-badge]");
                if (badge) {
                    badge.textContent = result.commenter_count;
                    badge.hidden = result.commenter_count === 0;
                }
                input.value = "";
                input.focus({ preventScroll: true });
            } catch (error) {
                const message = error.message || "The comment could not be added. Please try again.";
                if (window.Swal && typeof window.Swal.fire === "function") {
                    window.Swal.fire({ icon: "error", title: "Comment not added", text: message });
                } else {
                    window.alert(message);
                }
            } finally {
                delete form.dataset.submitting;
                submitButton.disabled = false;
            }
        });
    });

    if (window.location.hash === "#postComposer") {
        const postModal = document.getElementById("createPostModal");
        if (postModal instanceof HTMLDialogElement) {
            postModal.showModal();
        }
    }

    function closeMemberNavigation() {
        if (!memberHeader || !memberNavToggle) return;
        memberHeader.classList.remove("member-nav-open");
        memberNavToggle.setAttribute("aria-expanded", "false");
        memberNavToggle.setAttribute("aria-label", "Open navigation");
    }

    if (memberHeader && memberNavToggle && memberNavigation) {
        memberNavToggle.addEventListener("click", function () {
            const isOpen = memberHeader.classList.toggle("member-nav-open");
            memberNavToggle.setAttribute("aria-expanded", String(isOpen));
            memberNavToggle.setAttribute("aria-label", isOpen ? "Close navigation" : "Open navigation");
            memberNavToggle.querySelector("i").className = isOpen ? "fa-solid fa-xmark" : "fa-solid fa-bars";
        });

        memberNavigation.querySelectorAll("a").forEach(function (link) {
            link.addEventListener("click", closeMemberNavigation);
        });

        window.addEventListener("resize", function () {
            if (window.matchMedia("(min-width: 761px)").matches) closeMemberNavigation();
        });

        document.addEventListener("keydown", function (event) {
            if (event.key === "Escape") {
                closeMemberNavigation();
                document.querySelectorAll(".header-dropdown[open]").forEach(function (menu) {
                    menu.removeAttribute("open");
                });
            }
        });
    }

    document.querySelectorAll("[data-post-composer]").forEach(function (form) {
        const postType = form.elements.post_type;
        const donationFields = form.querySelector("[data-donation-fields]");
        const eventDateField = form.querySelector("[data-event-date-field]");
        const eventDateInput = eventDateField
            ? eventDateField.querySelector('input[name="event_date"]')
            : null;
        const donationBloodType = donationFields
            ? donationFields.querySelector('select[name="donation_blood_type"]')
            : null;
        const donationLocation = donationFields
            ? donationFields.querySelector('input[name="donation_location"]')
            : null;

        function updatePostFields() {
            const type = postType ? postType.value : "";
            const isEvent = type === "event";
            const isDonation = type === "donation";
            if (eventDateField) {
                eventDateField.hidden = !isEvent;
            }
            if (eventDateInput) {
                eventDateInput.required = isEvent;
            }
            if (donationFields) {
                donationFields.hidden = !isDonation;
            }
            if (donationBloodType) {
                donationBloodType.required = isDonation;
            }
            if (donationLocation) {
                donationLocation.required = isDonation;
            }
        }

        if (postType && postType.tagName === "SELECT") {
            postType.addEventListener("change", updatePostFields);
        }
        updatePostFields();
    });

    function announce(message) {
        let status = document.getElementById("dashboardStatus");
        if (!status) {
            status = document.createElement("div");
            status.id = "dashboardStatus";
            status.className = "dashboard-toast";
            status.setAttribute("role", "status");
            status.setAttribute("aria-live", "polite");
            document.body.appendChild(status);
        }
        status.textContent = message;
        status.classList.add("visible");
        window.clearTimeout(status.hideTimer);
        status.hideTimer = window.setTimeout(function () {
            status.classList.remove("visible");
        }, 3500);
    }

    document.querySelectorAll(".share-post-button").forEach(function (button) {
        button.addEventListener("click", async function () {
            const shareUrl = new URL(button.dataset.shareUrl, window.location.href).href;
            const shareTitle = button.dataset.shareTitle || "BloodLife community post";
            const shareForm = document.getElementById(button.dataset.shareForm);

            async function recordShare() {
                if (!shareForm) {
                    return;
                }

                try {
                    const response = await fetch(shareForm.action, {
                        method: "POST",
                        body: new FormData(shareForm),
                        credentials: "same-origin"
                    });
                    const result = await response.json();
                    if (!response.ok || !result.success) {
                        throw new Error("The share notification request failed.");
                    }
                    return true;
                } catch (error) {
                    console.error("Could not record the post share:", error);
                    announce("The post was shared, but its notification could not be recorded.");
                    return false;
                }
            }

            if (navigator.share) {
                try {
                    await navigator.share({ title: shareTitle, url: shareUrl });
                    await recordShare();
                    return;
                } catch (error) {
                    if (error && error.name === "AbortError") {
                        return;
                    }
                }
            }

            if (!navigator.clipboard || !navigator.clipboard.writeText) {
                announce("Sharing is not available in this browser. Copy the page address to share this post.");
                return;
            }

            try {
                await navigator.clipboard.writeText(shareUrl);
                if (await recordShare()) {
                    announce("Post link copied.");
                }
            } catch (error) {
                console.error("Could not copy the post link:", error);
                announce("Could not copy the post link. Please copy the page address manually.");
            }
        });
    });

    document.querySelectorAll(".confirm-cancel-form").forEach(function (form) {
        form.addEventListener("submit", function (event) {
            const submitter = event.submitter;
            if (submitter && submitter.value === "cancelled" &&
                !window.confirm("Cancel this blood request? You can no longer receive responses to it.")) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll(".confirm-delete-form").forEach(function (form) {
        form.addEventListener("submit", function (event) {
            if (form.dataset.deleteConfirmed === "true") {
                delete form.dataset.deleteConfirmed;
                return;
            }
            event.preventDefault();
            const isRequest = form.querySelector('[name="action"]')?.value === "delete_request";
            const title = isRequest ? "Delete this blood request?" : "Delete this post?";
            const detail = isRequest
                ? "Requests with donor responses or conversations are protected and cannot be deleted."
                : "This removes the post and its comments. Donation offers with message history are protected.";
            if (window.Swal && typeof window.Swal.fire === "function") {
                window.Swal.fire({
                    title: title,
                    text: detail,
                    icon: "warning",
                    showCancelButton: true,
                    confirmButtonText: "Delete",
                    cancelButtonText: "Keep it",
                    confirmButtonColor: "#b42332",
                    reverseButtons: true,
                    focusCancel: true
                }).then(function (result) {
                    if (result.isConfirmed) {
                        form.dataset.deleteConfirmed = "true";
                        form.requestSubmit();
                    }
                });
            } else if (window.confirm(title + " " + detail)) {
                form.dataset.deleteConfirmed = "true";
                form.requestSubmit();
            }
        });
    });

    document.querySelectorAll(".post-report-modal-form").forEach(function (form) {
        const modal = form.closest("dialog");
        const reason = form.querySelector('[name="report_reason_option"]');
        const otherField = form.querySelector(".report-other-field");
        const otherInput = form.querySelector('[name="report_reason_other"]');
        const errorMessage = form.querySelector(".report-modal-error");
        const submitButton = form.querySelector('[type="submit"]');
        let submitting = false;

        function updateOtherField() {
            const isOther = reason.value === "Other (please specify)";
            otherField.hidden = !isOther;
            otherInput.disabled = !isOther;
            otherInput.required = isOther;
            if (!isOther) otherInput.value = "";
            otherInput.setCustomValidity("");
            errorMessage.hidden = true;
        }

        reason.addEventListener("change", updateOtherField);
        otherInput.addEventListener("input", function () { otherInput.setCustomValidity(""); });
        modal.addEventListener("close", function () {
            form.reset();
            updateOtherField();
            errorMessage.hidden = true;
        });

        form.addEventListener("submit", async function (event) {
            event.preventDefault();
            if (submitting) return;
            if (reason.value === "Other (please specify)" && !otherInput.value.trim()) {
                otherInput.setCustomValidity("Please specify your reason.");
                otherInput.reportValidity();
                return;
            }
            if (!form.reportValidity()) return;

            submitting = true;
            submitButton.disabled = true;
            errorMessage.hidden = true;
            try {
                const formData = new FormData(form);
                formData.set("async", "1");
                const response = await fetch(form.action, {
                    method: "POST",
                    body: formData,
                    credentials: "same-origin",
                    headers: { Accept: "application/json" }
                });
                if (!response.headers.get("content-type")?.includes("application/json")) {
                    throw new Error("Your session may have expired. Please sign in and try again.");
                }
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.error || "We could not submit your report. Please try again.");
                }

                modal.close();
                const reportButton = document.querySelector('[data-modal-open="' + modal.id + '"]');
                if (reportButton) {
                    const reportedLabel = document.createElement("span");
                    reportedLabel.className = "reported-label";
                    reportedLabel.textContent = "Reported";
                    reportButton.replaceWith(reportedLabel);
                }
                if (window.Swal && typeof window.Swal.fire === "function") {
                    window.Swal.fire({ icon: "success", title: "Report submitted successfully.", confirmButtonText: "OK", confirmButtonColor: "#1E293B" });
                } else {
                    window.alert("Report submitted successfully.");
                }
            } catch (error) {
                errorMessage.textContent = error.message || "We could not submit your report. Please try again.";
                errorMessage.hidden = false;
            } finally {
                submitting = false;
                submitButton.disabled = false;
            }
        });
    });

    document.querySelectorAll(".confirm-report-form").forEach(function (form) {
        form.addEventListener("submit", function (event) {
            if (!window.confirm("Report this post to the BloodLife administrators for review?")) {
                event.preventDefault();
            }
        });
    });
});
