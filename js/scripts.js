(function ($) {
    'use strict';

    // ELEMENTS
    var $colorPicker = $('#wpSirColorPicker'),
        $sizesSelect = $('#wpSirResizeSizes'),
        $compressImageSlider = $('.wpSirSlider'),
        // $regenerateProgressBar = $("#wp-sir-regenerate-progress-bar"),
        // $regenerateProgressLabel = $("#wp-sir-regenerate-progress-label"),
        // $startRegenButton = $('#wp-sir-start-regenerate'),
        // $pauseRegenButton = $('#wp-sir-pause-regenerate'),
        // $resumeRegenerateButton = $('#wp-sir-resume-regenerate'),
        toggleButtons = document.getElementsByClassName('wp-sir-as-toggle');

    // STATES
    var regenStateDefault = {
        attachments: [], // page items to regenerate
        callback: null, // processed attachment callabck
        next_page: 1, // nextpage
        total_count: null // total items to regenerate
    },
        regenerateState = Object.assign({}, regenStateDefault),
        regeneratePaused = false,
        regenInProgress = false,
        regenXhr = null,
        regenRetryFunc = null;


    // ------------------------------------------------------------------------------------------
    // REGISTER EVENTS
    // ------------------------------------------------------------------------------------------
    // $startRegenButton.on('click', onRegenerate);
    // $pauseRegenButton.on('click', onPauseRegenerate);
    // $resumeRegenerateButton.on('click', onResumeRegenerate);
    //$regenerateInBackgroundButton.on('click', onRegenerateInBackground);
    // ------------------------------------------------------------------------------------------
    // INITILIAZE COLOR PICKER
    // ------------------------------------------------------------------------------------------

    $colorPicker.wpColorPicker();

    // ------------------------------------------------------------------------------------------
    // INITILIAZE MULTI SELECT
    // ------------------------------------------------------------------------------------------

    $sizesSelect.multipleSelect();

    // ------------------------------------------------------------------------------------------
    // INITILIAZE REGENERATE PROGESS BAR
    // ------------------------------------------------------------------------------------------

    $regenerateProgressBar.progressbar();


    // ------------------------------------------------------------------------------------------
    // INITILIAZE COMPRESSION SLIDER.
    // ------------------------------------------------------------------------------------------

    $compressImageSlider.each(function () {
        var handle = $(this).find('.wpSirSliderHandler');
        var inputElement = $('.' + $(this).data('input'));
        $(this).slider({
            create: function () {
                $(this).slider('value', inputElement.val());
                handle.text($(this).slider('value') + '%');
            },
            slide: function (event, ui) {
                handle.text(ui.value + '%');
                inputElement.val(ui.value);
            },
            change: function (event, ui) {
                handle.text(ui.value + '%');
            }
        });
    });

    // ------------------------------------------------------------------------------------------
    // INITILIAZE TOGGLE BUTTON.
    // ------------------------------------------------------------------------------------------

    for (let i = 0; i < toggleButtons.length; i++) {
        const span = document.createElement('span');

        if (toggleButtons[i].disabled) {
            span.classList.add('wp-sir-is-disabled');
        }
        span.classList.add('wp-sir-toggle-button');

        if (toggleButtons[i].checked) {
            span.classList.add('wp-sir-is-checked');
        }
        if (!toggleButtons[i].disabled) {
            span.addEventListener('click', (e) => {
                toggleButtons[i].checked = !toggleButtons[i].checked;
                toggleButtons[i].click();
                span.classList.toggle('wp-sir-is-checked');
            });
        }
        toggleButtons[i].parentNode.insertBefore(span, toggleButtons[i]);
    }

    /*  function onRegenerateInBackground() {
         $.post(wp_sir_object.ajax_url, {
             nonce: wp_sir_object.nonce,
             action: 'wp_sir/run_regenerate_in_background'
         }, function (response) {
             alert(response.data.message);
         }).fail(function (xhr, status, error) {
             console.log(xhr);
         });
     } */

    /**
     * Start regenerate.
     * @returns void
     */
    function onRegenerate() {
        try {
            $startRegenButton.hide();
            $pauseRegenButton.show();
            $regenerateProgressBar.progressbar('value', 0);
            if (!regenInProgress) {
                $regenerateProgressBar.show();
                $regenerateProgressLabel.text('Regenerating...');
                regenInProgress = true;
            }
            startRegenerate();
        } catch (error) {
            $regenerateProgressLabel.text('');
            $regenerateProgressBar.hide();
            $startRegenButton.show();
            $pauseRegenButton.hide();
        }
    }

    function onPauseRegenerate() {
        regeneratePaused = true;
        regenXhr.abort();
        $resumeRegenerateButton.text('Resume');
        $resumeRegenerateButton.show();
        $pauseRegenButton.hide();
    }

    function onResumeRegenerate() {
        regeneratePaused = false;
        $resumeRegenerateButton.hide();
        $pauseRegenButton.show();
        if (regenRetryFunc === null) { // resume
            regenThumbnail();
        } else { // retry
            regenRetryFunc();
        }
    }

    function startRegenerate() {
        $pauseRegenButton.show();
        $resumeRegenerateButton.hide();
        regenXhr = $.get(wp_sir_object.ajax_url,
            {
                action: 'wp_sir/get_image_attachments',
                nonce: wp_sir_object.nonce,
                page: regenerateState.next_page
            }
            , function (response) {
                regenerateState = response.data;
                // set progress max  ==  total of all attachments.
                $regenerateProgressBar.progressbar('option', 'max', regenerateState.total_count);
                // regenerate first chunk
                regenThumbnail();
            }, 'json').fail(function (xhr) {
                regenRetryFunc = startRegenerate;
                if (xhr.status !== 0) {
                    $resumeRegenerateButton.text('Retry');
                    $resumeRegenerateButton.show();
                    $pauseRegenButton.hide();
                    $regenerateProgressLabel.html(xhr.responseText || 'An error has been occured.');
                }

            });
    }

    function updateRegenerateState() {
        var processedCount = ($regenerateProgressBar.progressbar('value') || 0) + 1;
        $regenerateProgressBar.progressbar('value', processedCount);
        var processedAttachment = regenerateState.attachments[0];

        regenerateState.attachments.shift();

        var partiallyDone = regenerateState.attachments.length === 0 && processedCount < regenerateState.total_count;
        var allDone = regenerateState.attachments.length === 0 && processedCount === regenerateState.total_count;
        if (allDone) {
            regenInProgress = false;
            regenerateState = Object.assign({}, regenStateDefault);
            $pauseRegenButton.hide();
            $startRegenButton.show();
            $regenerateProgressLabel.text('All done.');
        } else {
            $regenerateProgressLabel.text('Regenerated: ' + processedAttachment['title']);
            if (partiallyDone) {
                startRegenerate();
            } else {
                regenThumbnail();
            }
        }

    }

    function regenThumbnail() {
        if (regeneratePaused) {
            return;
        }

        if (regenerateState.attachments.length === 0) {
            return;
        }

        $pauseRegenButton.show();
        $resumeRegenerateButton.hide();
        var payload = {
            action: 'wp_sir/regenerate_thumbnails',
            attachment_id: regenerateState.attachments[0]['ID'],
            nonce: wp_sir_object.nonce
        };

        regenXhr = $.post(wp_sir_object.ajax_url, payload, function (response) {
            updateRegenerateState();
        }).fail(function (xhr) {
            regenRetryFunc = regenThumbnail;
            if (xhr.status !== 0) {
                $resumeRegenerateButton.text('Retry');
                $resumeRegenerateButton.show();
                $pauseRegenButton.hide();
                $regenerateProgressLabel.html(xhr.responseText || 'An error has been occured.');
            }
        });
    }
})(jQuery);
