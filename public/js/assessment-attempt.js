(() => {
        const configNode = document.getElementById('assessmentAttemptConfig');
        if (! configNode) return;
        const settings = JSON.parse(configNode.textContent);
    const cards = Array.from(document.querySelectorAll('[data-question-card]'));
    const jumps = Array.from(document.querySelectorAll('[data-question-jump]'));
    const warningLimit = Number(settings.warningLimit);
    const preventCopyPaste = Boolean(settings.preventCopyPaste);
    const detectTabSwitch = Boolean(settings.detectTabSwitch);
    const screenshotProtection = Boolean(settings.screenshotProtection);
    const oneQuestionMode = Boolean(settings.oneQuestionMode);
    const questionTimeLimitSeconds = Number(settings.questionTimeLimitSeconds);
    const questionTimerEnabled = oneQuestionMode && questionTimeLimitSeconds > 0;
    const securityEventUrl = settings.securityEventUrl;
    const AUTO_SUBMIT_DELAY_MS = 1200;
    const closesAtMs = Number(settings.closesAtMs) || null;
    // Device clocks can be wrong; follow the server clock captured when the page was rendered.
    const serverClockOffsetMs = Number(settings.serverNowMs) ? Number(settings.serverNowMs) - Date.now() : 0;
    const serverNow = () => Date.now() + serverClockOffsetMs;
    let countdownInterval = null;
    let currentIndex = 0;
    let warnings = Number(settings.warnings);
    let isAutoSubmitting = false;
    let isFinalSubmitting = false;
    let isSubmitConfirmOpen = false;
    let questionTimerInterval = null;
    let pendingNextQuestionIndex = null;
    let nextQuestionConfirmed = false;
    const assessmentForm = document.getElementById('assessmentAttemptForm');
    const nextQuestionModalElement = document.getElementById('nextQuestionConfirmModal');
    const nextQuestionModal = nextQuestionModalElement ? new bootstrap.Modal(nextQuestionModalElement) : null;
    const submitConfirmModalElement = document.getElementById('submitConfirmModal');
    const submitConfirmModal = submitConfirmModalElement ? new bootstrap.Modal(submitConfirmModalElement) : null;
    let currentQuestionSecondsLeft = questionTimeLimitSeconds;
    const questionSecondsLeft = new Map(cards.map((card, index) => [index, questionTimeLimitSeconds]));
    const expiredQuestions = new Set();
    const lastSecurityIncidentByType = new Map();
    const textAnswerSelector = 'input[type="text"], textarea';
    const isTextAnswerField = (element = document.activeElement) => Boolean(element?.matches?.(textAnswerSelector));

    const closeSecurityWarning = () => {
        if (isAutoSubmitting) {
            return;
        }

        document.getElementById('securityWarningBackdrop')?.classList.remove('show');
    };

    const syncWarningDisplay = () => {
        const pageWarningCount = document.getElementById('warningCount');
        const warningCount = document.getElementById('securityWarningCount');
        const warningProgress = document.getElementById('securityWarningProgress');

        if (pageWarningCount) {
            pageWarningCount.textContent = String(warnings);
        }

        if (warningCount) {
            warningCount.textContent = `Warning ${warnings} of ${warningLimit}`;
        }

        if (warningProgress) {
            warningProgress.style.width = warningLimit > 0 ? `${Math.min((warnings / warningLimit) * 100, 100)}%` : '0%';
        }
    };

    const showSecurityWarning = (
        title = 'Security Warning',
        message = 'Restricted action detected. Stay on this assessment page.',
        locked = false,
        showWarningCount = true
    ) => {
        const backdrop = document.getElementById('securityWarningBackdrop');
        const warningTitle = document.getElementById('securityWarningTitle');
        const warningMessage = document.getElementById('securityWarningMessage');
        const acknowledgeButton = document.getElementById('acknowledgeSecurityWarning');
        const closeButton = document.getElementById('closeSecurityWarning');

        if (! backdrop) {
            return;
        }

        warningTitle.textContent = title;
        warningMessage.textContent = message;
        syncWarningDisplay();
        document.getElementById('securityWarningCount')?.classList.toggle('d-none', ! showWarningCount);
        acknowledgeButton.disabled = locked;
        closeButton.disabled = locked;
        acknowledgeButton.innerHTML = locked
            ? '<span class="spinner-border spinner-border-sm"></span> Submitting...'
            : '<span class="material-symbols-outlined">check_circle</span> I Understand';

        backdrop.classList.remove('show');
        window.setTimeout(() => {
            backdrop.classList.add('show');
        }, 10);
    };

    const applyLocalWarning = (eventType) => {
        if (warningLimit > 0 && warnings < warningLimit) {
            warnings += 1;
        }

        syncWarningDisplay();
        showSecurityWarning(
            'Security Warning',
            securityMessages[eventType] || 'Restricted action detected. Stay on this assessment page.'
        );
    };

    const formatQuestionTime = (seconds) => {
        const safeSeconds = Math.max(0, Number(seconds) || 0);
        const minutes = Math.floor(safeSeconds / 60);
        const remainingSeconds = safeSeconds % 60;

        return `${String(minutes).padStart(2, '0')}:${String(remainingSeconds).padStart(2, '0')}`;
    };

    const updateQuestionTimerDisplay = () => {
        const questionTimer = cards[currentIndex]?.querySelector('[data-question-time-remaining]');
        const questionTimerBar = cards[currentIndex]?.querySelector('[data-question-time-bar]');

        if (questionTimer) {
            questionTimer.textContent = expiredQuestions.has(currentIndex)
                ? 'Time is up'
                : formatQuestionTime(currentQuestionSecondsLeft);
        }

        if (questionTimerBar) {
            const percent = questionTimeLimitSeconds > 0
                ? Math.max(0, Math.min((currentQuestionSecondsLeft / questionTimeLimitSeconds) * 100, 100))
                : 0;

            questionTimerBar.style.width = `${percent}%`;
            questionTimerBar.classList.toggle('warning', percent <= 50 && percent > 20);
            questionTimerBar.classList.toggle('danger', percent <= 20);
        }
    };

    const stopQuestionTimer = () => {
        if (questionTimerInterval) {
            window.clearInterval(questionTimerInterval);
            questionTimerInterval = null;
        }
    };

    const saveCurrentQuestionTime = () => {
        if (! questionTimerEnabled || expiredQuestions.has(currentIndex)) {
            return;
        }

        questionSecondsLeft.set(currentIndex, Math.max(0, currentQuestionSecondsLeft));
    };

    const isQuestionAnswered = (card) => {
        if (! card) return false;
        const checked = card.querySelector('input[type="radio"]:checked');
        const textFields = Array.from(card.querySelectorAll('textarea, input[type="text"]'));
        const hasText = textFields.some(tf => tf.value.trim() !== '');
        return Boolean(checked || hasText);
    };

    const lockQuestion = (index, wasExpired = false) => {
        expiredQuestions.add(index);

        const card = cards[index];
        card?.classList.add('question-expired');
        card?.querySelectorAll('textarea, input[type="text"]').forEach((field) => {
            field.readOnly = true;
        });
        card?.querySelectorAll('input[type="radio"]').forEach((field) => {
            field.tabIndex = -1;
        });

        const jump = jumps[index];
        if (jump) {
            jump.classList.remove('active');
            if (wasExpired && ! isQuestionAnswered(card)) {
                jump.classList.add('expired');
            } else {
                jump.classList.add('completed');
            }
        }
    };

    const submitAfterQuestionTimer = () => {
        if (isFinalSubmitting || isAutoSubmitting) {
            return;
        }

        isFinalSubmitting = true;

        const questionTimer = cards[currentIndex]?.querySelector('[data-question-time-remaining]');

        if (questionTimer) {
            questionTimer.textContent = 'Submitting...';
        }

        document.getElementById('assessmentAttemptForm')?.submit();
    };

    const handleQuestionTimerExpired = () => {
        stopQuestionTimer();
        pendingNextQuestionIndex = null;
        nextQuestionConfirmed = false;
        nextQuestionModal?.hide();
        questionSecondsLeft.set(currentIndex, 0);
        lockQuestion(currentIndex, true);
        updateProgress();
        updateQuestionTimerDisplay();

        if (currentIndex < cards.length - 1) {
            window.setTimeout(() => setCurrentQuestion(currentIndex + 1), 700);
        } else {
            window.setTimeout(submitAfterQuestionTimer, 900);
        }
    };

    const startQuestionTimer = () => {
        stopQuestionTimer();

        if (! questionTimerEnabled || cards.length === 0) {
            return;
        }

        if (expiredQuestions.has(currentIndex)) {
            currentQuestionSecondsLeft = 0;
            updateQuestionTimerDisplay();
            return;
        }

        currentQuestionSecondsLeft = Number(questionSecondsLeft.get(currentIndex) ?? questionTimeLimitSeconds);
        updateQuestionTimerDisplay();

        if (currentQuestionSecondsLeft <= 0) {
            handleQuestionTimerExpired();
            return;
        }

        questionTimerInterval = window.setInterval(() => {
            currentQuestionSecondsLeft -= 1;
            questionSecondsLeft.set(currentIndex, currentQuestionSecondsLeft);
            updateQuestionTimerDisplay();

            if (currentQuestionSecondsLeft <= 0) {
                handleQuestionTimerExpired();
            }
        }, 1000);
    };

    const setCurrentQuestion = (index) => {
        if (! oneQuestionMode || cards.length === 0) {
            return;
        }

        saveCurrentQuestionTime();
        stopQuestionTimer();
        currentIndex = Math.min(Math.max(index, 0), Math.max(cards.length - 1, 0));
        document.getElementById('currentQuestion').textContent = String(currentIndex + 1);

        jumps.forEach((jump, jumpIndex) => {
            jump.classList.toggle('active', jumpIndex === currentIndex);
        });

        cards.forEach((card, cardIndex) => {
            card.classList.toggle('active-question', cardIndex === currentIndex);
        });

        cards[currentIndex]?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        startQuestionTimer();
    };

    const answeredQuestions = () => {
        return cards.filter((card) => {
            const checked = card.querySelector('input[type="radio"]:checked');
            const textField = card.querySelector('textarea, input[type="text"]');

            return Boolean(checked || (textField && textField.value.trim()));
        });
    };

    const updateProgress = () => {
        const answered = answeredQuestions();
        const percent = cards.length ? Math.round((answered.length / cards.length) * 100) : 0;

        document.getElementById('answeredCount').textContent = String(answered.length);
        document.getElementById('progressBar').style.width = `${percent}%`;

        if (! oneQuestionMode) {
            jumps.forEach((jump, index) => {
                jump.classList.toggle('answered', Boolean(answered.find((card) => Number(card.dataset.questionIndex) === index)));
            });
        }
    };

    const formatCountdown = (totalSeconds) => {
        const hours = Math.floor(totalSeconds / 3600);
        const minutes = Math.floor((totalSeconds % 3600) / 60);
        const seconds = totalSeconds % 60;

        return hours > 0
            ? `${hours}:${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`
            : `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
    };

    const stopCountdown = () => {
        if (countdownInterval) {
            window.clearInterval(countdownInterval);
            countdownInterval = null;
        }
    };

    const dismissOpenModals = () => {
        pendingNextQuestionIndex = null;
        nextQuestionConfirmed = false;
        nextQuestionModal?.hide();
        submitConfirmModal?.hide();
    };

    // Shared by the warning limit and the overall time limit: freeze the attempt, then submit once.
    const autoSubmitAssessment = (title, message, showWarningCount = true) => {
        if (isAutoSubmitting || isFinalSubmitting) {
            return;
        }

        isAutoSubmitting = true;
        stopQuestionTimer();
        stopCountdown();
        dismissOpenModals();
        showSecurityWarning(title, message, true, showWarningCount);

        window.setTimeout(() => {
            assessmentForm?.requestSubmit();
        }, AUTO_SUBMIT_DELAY_MS);
    };

    const updateCountdown = () => {
        const display = document.getElementById('timeRemaining');

        if (closesAtMs === null) {
            if (display) display.textContent = '--:--';
            return;
        }

        const remainingMs = Math.max(0, closesAtMs - serverNow());

        if (display) display.textContent = formatCountdown(Math.ceil(remainingMs / 1000));

        if (remainingMs === 0) {
            autoSubmitAssessment(
                'Time Is Up',
                'The time for this assessment has ended. Your answers will be submitted automatically.',
                false
            );
        }
    };

    const securityMessages = {
        copy_attempt: 'Copying assessment content is restricted.',
        cut_attempt: 'Cutting assessment content is restricted.',
        paste_attempt: 'Pasting content into this assessment is restricted.',
        context_menu_attempt: 'The context menu is restricted during this assessment.',
        tab_hidden: 'Leaving or hiding the assessment tab was detected.',
        window_blur: 'The assessment window lost focus.',
        print_shortcut: 'Printing assessment content is restricted.',
        screenshot_shortcut: 'A screenshot shortcut was detected.',
    };

    const eventIdentifier = () => {
        if (window.crypto?.randomUUID) {
            return window.crypto.randomUUID();
        }

        return `${Date.now()}-${Math.random().toString(16).slice(2)}`;
    };

    const recordWarning = async (eventType) => {
        const now = Date.now();
        const lastIncidentAt = Number(lastSecurityIncidentByType.get(eventType) || 0);

        if (
            isAutoSubmitting
            || isFinalSubmitting
            || isSubmitConfirmOpen
            || now - lastIncidentAt < 1200
        ) {
            return;
        }

        lastSecurityIncidentByType.set(eventType, now);
        applyLocalWarning(eventType);

        try {
            const response = await (window.portalFetch || fetch)(securityEventUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('#assessmentAttemptForm input[name="_token"]')?.value || '',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    event_uuid: eventIdentifier(),
                    event_type: eventType,
                }),
                credentials: 'same-origin',
                keepalive: true,
            });

            if (! response.ok) {
                throw new Error('Security event could not be recorded.');
            }

            const result = await response.json();
            warnings = Number(result.warning_count || 0);
            syncWarningDisplay();

            if (result.should_auto_submit) {
                autoSubmitAssessment(
                    'Warning Limit Reached',
                    'The warning limit was reached. Your assessment will be submitted automatically.'
                );
            }
        } catch (error) {
            console.warn('Security event recording failed.', error);
        }
    };

    document.querySelectorAll('input[type="radio"]').forEach((radio) => {
        radio.addEventListener('change', () => {
            const container = radio.closest('.options-container');
            container?.querySelectorAll('.option-label').forEach((label) => label.classList.remove('selected'));
            radio.closest('.option-label')?.classList.add('selected');
            updateProgress();
        });
    });

    document.querySelectorAll('textarea, input[type="text"]').forEach((field) => {
        field.addEventListener('input', updateProgress);
    });

    document.getElementById('acknowledgeSecurityWarning')?.addEventListener('click', closeSecurityWarning);
    document.getElementById('closeSecurityWarning')?.addEventListener('click', closeSecurityWarning);

    if (oneQuestionMode) {
        cards.forEach((card, index) => {
            card.querySelector('[data-next-question]')?.addEventListener('click', () => {
                if (!nextQuestionModal || index !== currentIndex || index >= cards.length - 1
                    || pendingNextQuestionIndex !== null || expiredQuestions.has(index) || isAutoSubmitting || isFinalSubmitting) return;

                pendingNextQuestionIndex = index;
                nextQuestionConfirmed = false;
                document.getElementById('leavingQuestionNumber').textContent = String(index + 1);
                document.getElementById('nextQuestionNumber').textContent = String(index + 2);
                document.getElementById('nextQuestionAnswerStatus').textContent = isQuestionAnswered(card)
                    ? 'Your current answer will be kept.'
                    : 'You have not answered this question. Continuing will leave it blank.';
                nextQuestionModal.show();
            });
        });

        nextQuestionModalElement?.addEventListener('shown.bs.modal', () => {
            // Expiry may occur while Bootstrap is still opening the modal.
            if (pendingNextQuestionIndex === null || nextQuestionConfirmed) nextQuestionModal.hide();
            else document.getElementById('stayOnQuestion')?.focus();
        });

        document.getElementById('confirmNextQuestion')?.addEventListener('click', () => {
            if (pendingNextQuestionIndex !== currentIndex || expiredQuestions.has(currentIndex)
                || nextQuestionConfirmed || isAutoSubmitting || isFinalSubmitting) return;

            nextQuestionConfirmed = true;
            document.getElementById('confirmNextQuestion').disabled = true;
            nextQuestionModal?.hide();
        });

        nextQuestionModalElement?.addEventListener('hidden.bs.modal', () => {
            const index = pendingNextQuestionIndex;
            const shouldAdvance = nextQuestionConfirmed && index === currentIndex
                && !expiredQuestions.has(index) && !isAutoSubmitting && !isFinalSubmitting;
            pendingNextQuestionIndex = null;
            nextQuestionConfirmed = false;
            document.getElementById('confirmNextQuestion').disabled = false;

            if (!shouldAdvance) return;
            stopQuestionTimer();
            questionSecondsLeft.set(index, 0);
            lockQuestion(index, false);
            updateProgress();
            setCurrentQuestion(index + 1);
        });
    }

    if (preventCopyPaste) {
        const restrictedEvents = {
            copy: 'copy_attempt',
            cut: 'cut_attempt',
            paste: 'paste_attempt',
            contextmenu: 'context_menu_attempt',
        };
        const isAnswerField = (element) => isTextAnswerField(element);

        Object.entries(restrictedEvents).forEach(([eventName, eventType]) => {
            document.addEventListener(eventName, (event) => {
                if (isAnswerField(event.target)) {
                    return;
                }

                event.preventDefault();
                recordWarning(eventType);
            });
        });

        document.querySelectorAll('[data-copy-protected]').forEach((section) => {
            section.addEventListener('selectstart', (event) => {
                if (isAnswerField(event.target)) {
                    return;
                }

                event.preventDefault();
                window.getSelection()?.removeAllRanges();
            });

            section.addEventListener('dragstart', (event) => {
                if (isAnswerField(event.target)) {
                    return;
                }

                event.preventDefault();
            });

            section.addEventListener('mouseup', (event) => {
                if (isAnswerField(event.target)) {
                    return;
                }

                window.getSelection()?.removeAllRanges();
            });
        });
    }

    if (screenshotProtection) {
        const screenshotKeys = new Set(['printscreen', 'printscrn', 'prtsc']);

        const screenshotShortcutType = (event) => {
            const key = String(event.key || '').toLowerCase();
            const code = String(event.code || '').toLowerCase();
            const printShortcut = (event.ctrlKey || event.metaKey) && key === 'p';
            const snippingShortcut = event.shiftKey && (event.ctrlKey || event.metaKey) && key === 's';
            const printScreenShortcut = screenshotKeys.has(key) || screenshotKeys.has(code);

            if (printShortcut) {
                return 'print_shortcut';
            }

            if (printScreenShortcut || snippingShortcut) {
                return 'screenshot_shortcut';
            }

            return null;
        };

        const handleScreenshotShortcut = (event) => {
            const eventType = screenshotShortcutType(event);

            if (! eventType) {
                return;
            }

            event.preventDefault();
            recordWarning(eventType);
        };

        document.addEventListener('keydown', handleScreenshotShortcut);
        document.addEventListener('keyup', handleScreenshotShortcut);
        window.addEventListener('beforeprint', () => recordWarning('print_shortcut'));
    }

    if (detectTabSwitch) {
        let departureRecorded = false;

        const recordDeparture = (eventType) => {
            if (departureRecorded) {
                return;
            }

            departureRecorded = true;
            recordWarning(eventType);
        };

        const resetDeparture = () => {
            if (! document.hidden && document.hasFocus()) {
                departureRecorded = false;
            }
        };

        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                recordDeparture('tab_hidden');
            } else {
                resetDeparture();
            }
        });

        window.addEventListener('blur', () => {
            window.setTimeout(() => {
                if (! document.hidden && ! document.hasFocus()) {
                    recordDeparture('window_blur');
                }
            }, 150);
        });
        window.addEventListener('focus', resetDeparture);
    }

    if (oneQuestionMode) {
        setCurrentQuestion(0);
    }

    submitConfirmModalElement?.addEventListener('shown.bs.modal', () => {
        isSubmitConfirmOpen = true;
    });

    submitConfirmModalElement?.addEventListener('hidden.bs.modal', () => {
        isSubmitConfirmOpen = false;
    });

    document.getElementById('confirmSubmitAssessment')?.addEventListener('click', () => {
        if (! assessmentForm || isAutoSubmitting || (oneQuestionMode && currentIndex < cards.length - 1)) {
            return;
        }

        isFinalSubmitting = true;
        isSubmitConfirmOpen = true;

        const button = document.getElementById('confirmSubmitAssessment');

        if (button) {
            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Submitting...';
        }

        assessmentForm.submit();
    });

    assessmentForm?.addEventListener('submit', (event) => {
        if (isAutoSubmitting || isFinalSubmitting) {
            return;
        }

        event.preventDefault();
        if (oneQuestionMode && currentIndex < cards.length - 1) return;
        updateProgress();

        const answered = answeredQuestions().length;
        const message = answered < cards.length
            ? `You answered ${answered} of ${cards.length} questions. You may still submit, but unanswered questions will be marked as blank.`
            : 'All questions have an answer. Submit your assessment now?';

        document.getElementById('submitConfirmMessage').textContent = message;
        document.getElementById('submitConfirmAnswered').textContent = `${answered} / ${cards.length}`;

        if (submitConfirmModal) {
            isSubmitConfirmOpen = true;
            submitConfirmModal.show();
        } else if (window.confirm(message)) {
            isFinalSubmitting = true;
            assessmentForm.submit();
        }
    });

    updateProgress();
    updateCountdown();

    if (closesAtMs !== null && ! isAutoSubmitting) {
        countdownInterval = window.setInterval(updateCountdown, 1000);
    }
})();
