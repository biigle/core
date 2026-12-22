<script>
import Annotation from './models/Annotation.js';
import AnnotationGuideline from '@/core/models/AnnotationGuideline.js';
import AnnotationsTab from './components/viaAnnotationsTab.vue';
import Echo from '@/core/echo.js';
import Events from '@/core/events.js';
import Keyboard from '@/core/keyboard.js';
import Labelbot from '@/annotations/mixins/labelbot.vue';
import LabelsTab from '@/annotations/components/labelsTab.vue';
import LabelTrees from '@/label-trees/components/labelTrees.vue';
import LoaderMixin from '@/core/mixins/loader.vue';
import Messages from '@/core/messages/store.js';
import Settings from './stores/settings.js';
import SettingsTab from './components/settingsTab.vue';
import Sidebar from '@/core/components/sidebar.vue';
import SidebarTab from '@/core/components/sidebarTab.vue';
import VideoAnnotationApi from './api/videoAnnotations.js';
import VideoApi from './api/videos.js';
import VideoLabelsTab from './components/videoLabelsTab.vue';
import VideoScreen from './components/videoScreen.vue';
import VideoTimeline from './components/videoTimeline.vue';
import {handleErrorResponse} from '@/core/messages/store.js';
import {computed, markRaw} from 'vue';
import {urlParams as UrlParams} from '@/core/utils.js';
import {confirm} from '@/core/messageBox.js';
import {AUTO_PAUSE_INDEFINITE} from './components/settingsTab.vue';
import {LABEL_TOOLTIP_MODES} from '@/annotations/utils.js';

class VideoError extends Error {}
class VideoNotProcessedError extends VideoError {}
class VideoNotFoundError extends VideoError {}
class VideoMimeTypeError extends VideoError {}
class VideoCodecError extends VideoError {}
class VideoMalformedError extends VideoError {}
class VideoTooLargeError extends VideoError {}

// Used to round and parse the video current time from the URL, as it is stored as an int
// there (without decimal dot).
const URL_CURRENT_TIME_DIVISOR = 1e4;

export default {
    mixins: [LoaderMixin, Labelbot],
    components: {
        videoScreen: VideoScreen,
        videoTimeline: VideoTimeline,
        sidebar: Sidebar,
        sidebarTab: SidebarTab,
        labelsTab: LabelsTab,
        labelTrees: LabelTrees,
        settingsTab: SettingsTab,
        annotationsTab: AnnotationsTab,
        videoLabelsTab: VideoLabelsTab,
    },
    data() {
        return {
            volumeId: null,
            videoId: null,
            videoDuration: 0,
            videoIds: [],
            videoUuid: '',
            videoFileUri: '',
            shapes: [],
            canEdit: false,
            canForce: false,
            video: null,
            labelTrees: [],
            selectedLabel: null,
            pendingAnnotation: null,
            annotations: [],
            videoSeeking: false,
            mediabunnyDecoding: false,
            settings: {
                annotationOpacity: 1,
                showMinimap: true,
                autoplayDraw: 0,
                autoPause: 0,
                showLabelTooltip: LABEL_TOOLTIP_MODES.OFF,
                showMousePosition: false,
                playbackRate: 1.0,
                jumpStep: 5.0,
                showProgressIndicator: true,
                showThumbnailPreview: true,
                enableJumpByFrame: false,
                muteVideo: true,
                singleAnnotation: false,
                draftAnnotationUsesLabelColor: true
            },
            openTab: '',
            urlParams: {
                x: 0,
                y: 0,
                r: 0,
                t: 0,
            },
            initialCurrentTime: 0,
            initialMapCenter: [0, 0],
            initialMapResolution: 0,
            initialFocussedAnnotation: 0,
            activeAnnotationFilter: null,
            // Part of annotationRevision. The revision sum of the filtered annotations
            // alone may not change if a different filter is applied.
            filterRevision: 0,
            resizingTimeline: false,
            timelineOffsetReference: 0,
            timelineHeightReference: 0,
            fixedTimelineOffset: 0,
            currentTimelineOffset: 0,
            errors: {},
            error: null,
            user: null,
            attachingLabel: false,
            swappingLabel: false,
            forceSwappingLabel: false,
            disableJobTracking: false,
            supportsJumpByFrame: false,
            hasCrossOriginError: false,
            videoFilenames: null,
            focusInputFindlabel: false,
            corsRequestBreaksVideo: false,
            attemptWithCors: false,
            invalidMoovAtomPosition: false,
            videoPopout: null,
            isVideoPopout: false,
            // This is used to enable selecting labels via keyboard shortcut from the
            // video popout window.
            selectedFavouriteLabel: undefined,
            autoPauseTimeout: 0,
            autoPauseTimeoutId: undefined,
            projectIds: [],
            annotationGuidelines: [],
            mustUseAnnotationGuideline: false,
            annotationGuideline: null,
        };
    },
    provide() {
        return {
            labelTrees: computed(() => this.labelTrees),
        };
    },
    computed: {
        // Informational guidelines only affect what is shown and are not sent.
        annotationGuidelineId() {
            if (this.annotationGuideline?.isEnforced) {
                return this.annotationGuideline.id;
            }

            return null;
        },
        // The native "seeked" event fires before mediabunny has drawn the frame that
        // belongs to currentTime. Until then, the displayed frame may not be the one
        // that annotations would be created at.
        seeking() {
            return this.videoSeeking || this.mediabunnyDecoding;
        },
        selectedAnnotations() {
            return this.filteredAnnotations.filter((a) => a.isSelected);
        },
        filteredAnnotations() {
            if (this.hasActiveAnnotationFilter) {
                return this.filterAnnotationsKeepingLabelbot(this.activeAnnotationFilter, this.annotations);
            }

            return this.annotations;
        },
        hasActiveAnnotationFilter() {
            return this.activeAnnotationFilter !== null;
        },
        timelineHeightOffset() {
            return this.fixedTimelineOffset + this.currentTimelineOffset;
        },
        screenHeightOffset() {
            return -1 * this.timelineHeightOffset;
        },
        classObject() {
            if (this.resizingTimeline) {
                return 'resizing-timeline';
            }

            return '';
        },
        hasSiblingVideos() {
            return this.videoIds.length > 1;
        },
        hasError() {
            return this.error !== null;
        },
        hasVideoError() {
            return this.error instanceof VideoError;
        },
        hasNotProcessedError() {
            return this.error instanceof VideoNotProcessedError;
        },
        hasNotFoundError() {
            return this.error instanceof VideoNotFoundError;
        },
        hasMimeTypeError() {
            return this.error instanceof VideoMimeTypeError;
        },
        hasCodecError() {
            return this.error instanceof VideoCodecError;
        },
        hasMalformedError() {
            return this.error instanceof VideoMalformedError;
        },
        hasTooLargeError() {
            return this.error instanceof VideoTooLargeError;
        },
        errorClass() {
            if (this.hasVideoError) {
                if (this.error instanceof VideoNotProcessedError) {
                    return 'panel-warning text-warning';
                } else {
                    return 'panel-danger text-danger';
                }
            }

            return '';
        },
        annotationsHiddenByFilter() {
            return this.annotations.length !== this.filteredAnnotations.length;
        },
        annotationCount() {
            return this.annotations.length;
        },
        reachedTrackedAnnotationLimit() {
            return this.disableJobTracking;
        },
        annotationsAreHidden() {
            return this.settings.annotationOpacity === 0;
        },
        hasVideoPopout() {
            return this.videoPopout !== null;
        },
        // This is required for reliable updates in the video popout. Use the filtered
        // annotations because these are rendered. Otherwise, the video screen is not
        // updated if an annotation is shown or hidden by the filter (e.g. while a LabelBOT
        // popup is open).
        annotationRevision() {
            return this.filteredAnnotations.reduce(function (carry, annotation) {
                return carry + annotation.revision;
            }, this.filterRevision);
        },
    },
    methods: {
        prepareAnnotation(annotation) {
            // Use annotations as raw (non-reactive) objects for performance reasons.
            // Reactive properties are selectively set in the Annotation class.
            return markRaw(new Annotation(annotation));
        },
        setAnnotations(args) {
            this.annotations = args[0].body.map(this.prepareAnnotation);
        },
        addCreatedAnnotation(response) {
            let annotation = this.prepareAnnotation(response.body);
            this.annotations.push(annotation);

            return annotation;
        },
        setMediabunnyDecoding(active) {
            this.mediabunnyDecoding = active;
        },
        seek(time, force) {
            if (this.seeking || this.labelbotHasPendingRequests) {
                return Promise.resolve();
            }

            if (this.video.currentTime === time && force !== true) {
                return Promise.resolve();
            }

            this.closeAllLabelbotPopups();

            let promise = new Promise((resolve, reject) => {
                this.video.addEventListener('seeked', resolve);
                this.video.addEventListener('error', reject);
            });
            this.videoSeeking = true;
            this.video.currentTime = time;

            return promise;
        },
        startSeeking() {
            this.videoSeeking = true;
            // We close LabelBOT's popups if the jump by frame option is enabled too
            this.closeAllLabelbotPopups();
        },
        selectAnnotation(annotation, time, shift) {
            if (this.attachingLabel) {
                this.attachAnnotationLabel(annotation);

                return Promise.resolve();
            } else if (this.swappingLabel) {
                this.swapAnnotationLabel(annotation);

                return Promise.resolve();
            } else if (this.forceSwappingLabel) {
                this.forceSwapAnnotationLabel(annotation);

                return Promise.resolve();
            }

            if (shift) {
                return this.selectAnnotations([annotation], [], time);
            } else {
                return this.selectAnnotations([annotation], this.selectedAnnotations, time);
            }
        },
        selectAnnotations(selected, deselected, time) {
            // Deselect first because previously selected annotations might be
            // selected again.
            deselected.forEach(function (annotation) {
                annotation.selected = false;
            });

            let hadSelected = this.selectedAnnotations.length > 0;

            selected.forEach(function (annotation) {
                annotation.selected = time;
            });


            if (time !== undefined && hadSelected === false) {
                return this.seek(time);
            }

            return Promise.resolve();
        },
        deselectAnnotation(annotation) {
            if (annotation) {
                annotation.selected = false;
            } else {
                this.selectedAnnotations.forEach(function (annotation) {
                    annotation.selected = false;
                });
            }
        },
        updatePendingAnnotation(pendingAnnotation) {
            if (!pendingAnnotation) {
                this.pendingAnnotation = null;
                return;
            }

            // The frames and points arrays are copied for two reasons:
            // 1: To create raw arrays instead of refs.
            // 2. To create objects of this window if the pending annotation was sent
            // from the videoContainerProxy popup window. If objects of the other window
            // are used, watchers for these properties will not fire when updated.
            const frames = Array.from(pendingAnnotation.frames);
            const points = Array.from(pendingAnnotation.points);

            if (this.pendingAnnotation) {
                this.pendingAnnotation.frames = frames;
                this.pendingAnnotation.points = points;
            } else {
                this.pendingAnnotation = markRaw(new Annotation({
                    points: points,
                    frames: frames,
                    shape: this.shapes[pendingAnnotation.shape],
                    labels: this.getCurrentLabelsArray(),
                    pending: true,
                    screenshotPromise: pendingAnnotation.screenshotPromise,
                }));
            }
        },
        async createAnnotation(pendingAnnotation, track = false) {
            const pendingAnnotationFeature = pendingAnnotation.feature;
            delete pendingAnnotation.feature;

            this.updatePendingAnnotation(pendingAnnotation);
            // Save this because it is still  required when there may already be another
            // this.pendingAnnotation.
            pendingAnnotation = this.pendingAnnotation;
            this.annotations.push(pendingAnnotation);

            // Catch an edge case where the time of the last key frame is greater than
            // the actual video duration.
            // See: https://github.com/biigle/core/issues/305
            let frameCount = pendingAnnotation.frames.length;
            if (this.videoDuration > 0 && frameCount > 0 && pendingAnnotation.frames[frameCount - 1] > this.videoDuration) {
                pendingAnnotation.frames[frameCount - 1] = this.videoDuration;
            }

            let newAnnotation = {
                points: pendingAnnotation.points,
                frames: pendingAnnotation.frames,
                shape: this.shapes[pendingAnnotation.shape],
            };

            if (track) {
                newAnnotation.track = true;
            }

            if (this.annotationGuidelineId) {
                newAnnotation.guideline_id = this.annotationGuidelineId;
            }

            if (!this.labelbotIsActive) {
                newAnnotation.label_id = this.selectedLabel.id;

                return this.saveAnnotation(newAnnotation, pendingAnnotation, track)
                    .catch(handleErrorResponse);
            }

            // Don't let a running auto-pause timer resume playback while LabelBOT is
            // computing, because the LabelBOT popup is anchored to the current frame.
            this.cancelAutoPlay();

            try {
                newAnnotation.labelbotImage = await pendingAnnotation.screenshotPromise;
                // We need to add the feature and the pending annotation to the new annotation
                // in case LabelBOT returns no results
                newAnnotation.feature = pendingAnnotationFeature;
                newAnnotation.pendingAnnotation = pendingAnnotation;
                // We wrap it inside an arrow function to prevent immediate execution
                newAnnotation.removeCallback = () => this.removeAnnotation(pendingAnnotation);
            } catch (e) {
                Messages.danger(e.message);
                this.removeAnnotation(pendingAnnotation);

                return;
            }

            return this.saveLabelbotAnnotation(
                newAnnotation,
                (annotation) => this.saveAnnotation(annotation, pendingAnnotation, track)
            )
                .then((annotation) => {
                    this.showLabelbotPopup(annotation);
                    return annotation;
                })
                .catch(handleErrorResponse);
        },
        saveAnnotation(newAnnotation, pendingAnnotation, track = false) {
            let labelBotReturnedNoResults = false;
            return VideoAnnotationApi.save({id: this.videoId}, newAnnotation)
                .then((res) => {
                    // If LabelBOT is active and returns no result we receive 204 and return null
                    if (res.status === 204) {
                        labelBotReturnedNoResults = true;
                        return null;
                    }

                    if (track) {
                        this.disableJobTracking = res.body.trackingJobLimitReached;
                    }
                    return this.addCreatedAnnotation(res);
                }, (res) => {
                    this.disableJobTracking = res.status === 429;
                    throw res;
                })
                .finally(() => {
                    if (!labelBotReturnedNoResults) {
                        this.removeAnnotation(pendingAnnotation);
                    }
                });
        },
        createRestoredLabelbotAnnotation(annotation) {
            let newAnnotation = {
                label_id: annotation.label_id,
                points: annotation.points,
                frames: annotation.frames,
                shape: annotation.shape,
                track: annotation.track,
            };

            if (this.annotationGuidelineId) {
                newAnnotation.guideline_id = this.annotationGuidelineId;
            }

            this.saveAnnotation(newAnnotation, annotation.pendingAnnotation, annotation.track)
                .then((savedAnnotation) => {
                    if (annotation.track) {
                        this.setAnnotationTrackingState(savedAnnotation);
                    }
                })
                .catch(handleErrorResponse);
        },
        trackAnnotation(pendingAnnotation) {
            this.createAnnotation(pendingAnnotation, true)
                .then(this.setAnnotationTrackingState);
        },
        setAnnotationTrackingState(annotation) {
            // If LabelBOT returns no result, then the annotation has no id
            // Tracking state will be set later, if a label was assigned to the pending annotation
            if (annotation && annotation.id) {
                annotation.startTracking();
            }
        },
        getCurrentLabelsArray() {
            if (!this.selectedLabel) {
                return [];
            }

            return [{
                label_id: this.selectedLabel.id,
                label: this.selectedLabel,
                user: this.user
            }];
        },
        handleSelectedLabel(label) {
            this.selectedLabel = label;
            if (this.pendingAnnotation) {
                this.pendingAnnotation.labels = this.getCurrentLabelsArray();
            }
        },
        handleDeselectedLabel() {
            this.handleSelectedLabel(null);
        },
        handleSelectedAnnotationGuideline(guideline) {
            this.annotationGuideline = guideline;
        },
        // This is used when the video popout is open and no videoScreen with the delete
        // event handler exists in this window.
        async deleteSelectedAnnotationsOrKeyframes() {
            if (this.selectedAnnotations.length === 0) {
                return;
            }

            const annotations = this.selectedAnnotations.slice();
            if (await confirm('Are you sure that you want to delete all selected annotations/keyframes?', {okText: 'Delete', okType: 'danger'})) {
                this.deleteAnnotationsOrKeyframes(annotations);
            }
        },
        deleteAnnotationsOrKeyframes(selectedAnnotations) {
            selectedAnnotations.map(a => ({annotation: a, time: this.video.currentTime}))
                .forEach(this.deleteAnnotationOrKeyframe);
        },
        deleteAnnotationOrKeyframe(event) {
            let annotation = event.annotation;
            if (annotation.isClip && annotation.hasKeyframe(event.time)) {
                annotation.deleteKeyframe(event.time)
                    .catch(handleErrorResponse);
            } else {
                annotation.delete()
                    .then(() => this.removeAnnotation(annotation))
                    .catch(handleErrorResponse);
            }
        },
        handleVideoSeeked() {
            this.videoSeeking = false;
        },
        modifyAnnotations(event) {
            event.forEach(this.modifyAnnotation);
        },
        modifyAnnotation(event) {
            event.annotation.modify(event.time, event.points)
                .catch(handleErrorResponse);
        },
        handleUpdatedSettings(key, value) {
            // This needs extra handling because it uses the same mechanism than the image
            // annotation tool, which stores the settings differently.
            if (key === 'labelbotTimeout') {
                this.labelbotTimeout = value;
            } else {
                this.settings[key] = value;
            }
        },
        handleOpenedTab(name) {
            Settings.set('openTab', name);
        },
        handleClosedTab() {
            Settings.delete('openTab');
        },
        handleToggledTab() {
            if (this.$refs.videoScreen) {
                this.$refs.videoScreen.updateSize();
            }
        },
        removeAnnotation(annotation) {
            let index = this.annotations.indexOf(annotation);
            if (index !== -1) {
                this.annotations.splice(index, 1);
            }
        },
        splitAnnotation(annotation, time) {
            annotation.split(time).then(this.addCreatedAnnotation, handleErrorResponse);
        },
        linkAnnotations(annotations) {
            annotations[0].link(annotations[1], this.annotationGuidelineId)
                .then(() => this.removeAnnotation(annotations[1]))
                .catch(handleErrorResponse);
        },
        updateMapUrlParams(center, resolution) {
            this.urlParams.x = Math.round(center[0]);
            this.urlParams.y = Math.round(center[1]);
            this.urlParams.r = Math.round(resolution * 100);
        },
        updateVideoUrlParams() {
            this.urlParams.t = Math.round(this.video.currentTime * URL_CURRENT_TIME_DIVISOR);
        },
        restoreUrlParams() {
            if (UrlParams.get('r') !== undefined) {
                this.initialMapResolution = parseInt(UrlParams.get('r'), 10) / 100;
            }

            if (UrlParams.get('x') !== undefined && UrlParams.get('y') !== undefined) {
                this.initialMapCenter = [
                    parseInt(UrlParams.get('x'), 10),
                    parseInt(UrlParams.get('y'), 10),
                ];
            }

            if (UrlParams.get('t') !== undefined) {
                this.initialCurrentTime = parseInt(UrlParams.get('t'), 10) / URL_CURRENT_TIME_DIVISOR;
            }

            if (UrlParams.get('annotation') !== undefined) {
                this.initialFocussedAnnotation = parseInt(UrlParams.get('annotation'), 10);
            }
        },
        maybeInitCurrentTime() {
            // Ignore initial time if an initial annotation is selected.
            if (this.initialCurrentTime === 0 || this.selectedAnnotations.length > 0) {
                return Promise.resolve();
            }

            return this.seek(this.initialCurrentTime);
        },
        maybeFocusInitialAnnotation() {
            if (this.initialFocussedAnnotation) {
                let annotation = this.annotations.find(annotation => annotation.id === this.initialFocussedAnnotation);
                if (annotation) {
                    return this.selectAnnotation(annotation, annotation.startFrame)
                        .then(() => this.$refs.videoScreen.focusAnnotation(annotation));
                }
            }

            return Promise.resolve();
        },
        async detachAnnotationLabel(annotation, annotationLabel) {
            if (annotation.labels.length > 1) {
                annotation.detachAnnotationLabel(annotationLabel)
                    .catch(handleErrorResponse);
            } else if (await confirm('Detaching the last label of an annotation deletes the whole annotation. Do you want to delete the annotation?', {okText: 'Delete', okType: 'danger'})) {
                annotation.delete()
                    .then(() => this.removeAnnotation(annotation))
                    .catch(handleErrorResponse);
            }
        },
        attachAnnotationLabel(annotation) {
            annotation
                .attachAnnotationLabel(this.selectedLabel, this.annotationGuidelineId)
                .catch(handleErrorResponse);
        },
        swapAnnotationLabel(annotation, options) {
            const newLabel = options?.label || this.selectedLabel;
            let labels = annotation.labels.slice();
            if (options?.force !== true) {
                labels = labels.filter(l => l.user_id === this.user.id);
            }
            const lastLabel = labels.sort((a, b) => a.id - b.id).pop();

            // Can't use this.attachAnnotationLabel() because detachAnnotationLabel()
            // should not be called on error.
            annotation.attachAnnotationLabel(newLabel, this.annotationGuidelineId)
                .then(() => {
                    if (lastLabel) {
                        this.detachAnnotationLabel(annotation, lastLabel);
                    }
                })
                .catch(handleErrorResponse);
        },
        forceSwapAnnotationLabel(annotation) {
            this.swapAnnotationLabel(annotation, {force: true});
        },
        swapAnnotationLabelTo(annotation, label) {
            this.swapAnnotationLabel(annotation, {label});
        },
        setActiveAnnotationFilter(filter) {
            this.activeAnnotationFilter = filter;
            this.filterRevision += 1;
        },
        resetAnnotationFilter() {
            if (this.activeAnnotationFilter) {
                this.activeAnnotationFilter.reset();
            }
            this.activeAnnotationFilter = null;
            this.filterRevision += 1;
        },
        handleRequiresSelectedLabel() {
            Messages.info('Please select a label first.');
            this.$refs.sidebar.handleOpenTab('labels');
        },
        startUpdateTimelineHeight(e) {
            e.preventDefault();
            this.resizingTimeline = true;
            this.timelineOffsetReference = e.clientY;
            this.timelineHeightReference = this.$refs.videoTimeline.$el.offsetHeight;
        },
        updateTimelineHeight(e) {
            if (this.resizingTimeline) {
                e.preventDefault();
                this.currentTimelineOffset = this.timelineOffsetReference - e.clientY;
            }
        },
        finishUpdateTimelineHeight() {
            if (this.resizingTimeline) {
                this.resizingTimeline = false;
                // Use the actual element height to calculate the new offset because
                // the height is restricted with percent values in CSS. The value in
                // currentTimelineOffset is not restricted. Even if the element
                // height would be correct, the next resize attempt may not work as
                // expected because fixedTimelineOffset is too small/large and the
                // mouse would have to move a bit to reach the threshold that is set
                // via CSS.
                this.fixedTimelineOffset = this.fixedTimelineOffset + this.$refs.videoTimeline.$el.offsetHeight - this.timelineHeightReference;
                this.currentTimelineOffset = 0;
            }
        },
        handleVideoInformationResponse(response) {
            let video = response.body;

            if (video.error === this.errors['not-found']) {
                throw new VideoNotFoundError();
            } else if (video.error === this.errors['mimetype']) {
                throw new VideoMimeTypeError();
            } else if (video.error === this.errors['codec']) {
                throw new VideoCodecError();
            } else if (video.error === this.errors['malformed']) {
                throw new VideoMalformedError();
            } else if (video.error === this.errors['too-large']) {
                throw new VideoTooLargeError();
            } else if (video.error === this.errors['moov-atom']) {
                this.invalidMoovAtomPosition = true;
            } else if (video.size === null) {
                throw new VideoNotProcessedError();
            }

            this.error = null;
            this.videoDuration = video.duration;
            this.videoUuid = video.uuid;

            return video;
        },
        handleVideoError(error) {
            if (error instanceof VideoError) {
                this.error = error;
            } else {
                this.error = true;
                handleErrorResponse(error);
            }
        },
        fetchVideoContent(video) {
            let videoPromise = new Promise((resolve) => {
                this.video.addEventListener('canplay', resolve, { once: true });
                this.video.addEventListener('error', (e) => {
                    this.corsRequestBreaksVideo = e.target.error.code === MediaError.MEDIA_ERR_SRC_NOT_SUPPORTED;
                    resolve();
                }, { once: true });
            });

            videoPromise.finally(() => { this.attemptWithCors = false; });

            // Try requesting video by using CORS
            this.video.setAttribute('crossOrigin', '');
            this.attemptWithCors = true;
            this.video.src = this.videoFileUri.replace(':id', video.id);

            return videoPromise;
        },
        fetchAnnotations(videoPromise) {
            let annotationPromise = VideoAnnotationApi.query({ id: this.videoId });
            return Promise.all([annotationPromise, videoPromise])
                .then(this.setAnnotations)
                .then(this.maybeFocusInitialAnnotation)
                .then(this.maybeInitCurrentTime);
        },
        maybeFetchVideoWithoutCors(promise) {
            if (!this.corsRequestBreaksVideo) {
                return promise;
            }

            let videoPromise = new Promise((resolve) => {
                this.video.addEventListener('canplay', resolve, { once: true });
            });

            // Request video without CORS to allow video playback again
            this.video.removeAttribute('crossOrigin');
            this.video.src = this.videoFileUri.replace(':id', this.videoId);

            return videoPromise;
        },
        loadVideo(id) {
            this.videoId = id;
            Events.emit('video.id', id);
            UrlParams.setSlug(id, -2);
            this.startLoading();

            let promise = VideoApi.get({id})
                .then(this.handleVideoInformationResponse)
                .then(this.fetchVideoContent)
                .then(this.maybeFetchVideoWithoutCors)
                .then(this.fetchAnnotations)
                .then(this.checkCORSProperty)
                .catch(this.handleVideoError)
                .finally(() => {
                    this.finishLoading();
                    // Avoid spinning wheel continuing to be displayed after moving fast through videos
                    this.videoSeeking = false;
                });

            return promise;
        },
        checkCORSProperty() {
            let testCanvas = document.createElement('canvas');
            let ctx = testCanvas.getContext('2d');
            ctx.drawImage(this.video, 0, 0);
            try {
                ctx.getImageData(0, 0, 1, 1);
            } catch {
                this.hasCrossOriginError = true;
            }
        },
        showPreviousVideo() {
            if (!this.hasSiblingVideos || this.labelbotHasPendingRequests) {
                return;
            }

            this.closeAllLabelbotPopups();

            this.reset();
            let length = this.videoIds.length;
            let index = (this.videoIds.indexOf(this.videoId) + length - 1) % length;

            this.loadVideo(this.videoIds[index]).then(this.updateVideoUrlParams);
        },
        showNextVideo() {
            if (!this.hasSiblingVideos || this.labelbotHasPendingRequests) {
                return;
            }

            this.closeAllLabelbotPopups();

            this.reset();
            let length = this.videoIds.length;
            let index = (this.videoIds.indexOf(this.videoId) + length + 1) % length;

            this.loadVideo(this.videoIds[index]).then(this.updateVideoUrlParams);
        },
        reset() {
            this.annotations = [];
            this.videoSeeking = false;
            this.initialCurrentTime = 0;
            this.initialFocussedAnnotation = 0;
            this.$refs.videoTimeline.reset();
            // The video screen may be gone if the video popout is open.
            if (this.$refs.videoScreen) {
                this.$refs.videoScreen.reset();
            }
        },
        initVideoIds(ids) {
            // Look for a sequence of video IDs in local storage. This sequence is
            // produced by the volume overview page when the files are sorted or
            // filtered. We want to reflect the same ordering or filtering here
            // in the annotation tool.
            let storedSequence = window.localStorage.getItem(`biigle.volumes.${this.volumeId}.files`);
            if (storedSequence) {
                // If there is such a stored sequence, filter out any image IDs that
                // do not belong to the volume (any more), since some of them may
                // have been deleted in the meantime.
                let map = {};
                ids.forEach(function (id) {
                    map[id] = null;
                });
                return JSON.parse(storedSequence).filter((id) => map.hasOwnProperty(id));
            }

            return ids;
        },
        handleAttachingLabelActive(attaching) {
            this.attachingLabel = attaching;
        },
        handleSwappingLabelActive(swapping) {
            this.swappingLabel = swapping;
        },
        handleForceSwappingLabelActive(swapping) {
            this.forceSwappingLabel = swapping;
        },
        initializeEcho() {
            // Use the websocket connection to get events on object tracking.
            // Previously this was done with XHR polling.
            Echo.getInstance().private(`user-${this.user.id}`)
                .listen('.Biigle\\Events\\ObjectTrackingSucceeded', this.handleSucceededTracking)
                .listen('.Biigle\\Events\\ObjectTrackingFailed', this.handleFailedTracking);
        },
        handleSucceededTracking(event) {
            let annotation = this.annotations.find(a => a.id === event.annotation.id);
            if (annotation) {
                this.disableJobTracking = false;
                annotation.finishTracking(event.annotation);
            }
        },
        handleFailedTracking(event) {
            let annotation = this.annotations.find(a => a.id === event.annotation.id);
            if (annotation) {
                this.disableJobTracking = false;
                annotation.failTracking();
            }
        },
        handleInvalidShape(shape) {
            let count;
            switch (shape) {
                case 'Circle':
                    Messages.danger('Invalid shape. Circle needs non-zero radius');
                    return;
                case 'LineString':
                    shape = 'Line';
                    count = 2;
                    break;
                case 'Polygon':
                    count = 'at least 3';
                    break;
                case 'Rectangle':
                case 'Ellipse':
                    count = 4;
                    break;
                default:
                    return;
            }
            Messages.danger(`Invalid shape. ${shape} needs ${count} different points.`);
        },
        selectLastAnnotation() {
            let lastAnnotation = this.annotations.reduce((lastAnnotated, a) => a.id > lastAnnotated.id ? a : lastAnnotated, { id: 0 });
            this.selectAnnotations([lastAnnotation], this.selectedAnnotations, lastAnnotation.startFrame);
        },
        openSidebarLabels() {
            this.$refs.sidebar.handleOpenTab('labels');
            this.setFocusInputFindLabel();
        },
        setFocusInputFindLabel() {
            this.focusInputFindlabel = false;
            this.$nextTick(() => {
                this.focusInputFindlabel = true;
            });
        },
        dismissMoovAtomError() {
            this.invalidMoovAtomPosition = false;
        },
        handleVideoPopout() {
            if (this.hasVideoPopout) {
                this.videoPopout.close();
                this.videoPopout = null;
            } else {
                window.$videoContainer = this;
                const url = biigle.$require('videos.popupUrl');
                this.videoPopout = markRaw(window.open(url, '_blank', 'popup=true'));
                if (this.videoPopout) {
                    this.videoPopout.addEventListener('beforeunload', () => {
                        // This event could also happen if the popup is reloaded, which
                        // would break the connection to the opener. So we close the
                        // popup here for good to make sure.
                        this.videoPopout.close();
                        this.videoPopout = null;
                        delete window.$videoContainer;
                    });
                } else {
                    delete window.$videoContainer;
                }
            }
        },
        handleInitMap(map) {
            // Update reference in screenshot button if the popout is closed.
            Events.emit('videos.map.init', map);
        },
        togglePlaying() {
            if (this.labelbotHasPendingRequests) {
                return;
            }

            if (this.video.paused) {
                if (this.autoPauseTimeout) {
                    this.cancelAutoPlay();
                } else {
                    this.video.play();
                }
            } else {
                this.video.pause();
            }
        },
        handleReachedAnnotation(frame) {
            if (!this.video.paused && this.settings.autoPause > 0) {
                this.video.pause();
                // Set this before calling seek() to avoid a flashing "timer-button" in
                // the videoScreen.
                if (this.settings.autoPause < AUTO_PAUSE_INDEFINITE) {
                    this.autoPauseTimeout = this.settings.autoPause * 1000;
                }
                this.seek(frame).then(() => {
                    // Check autoPauseTimeout again because the timeout could have been
                    // cancelled while the video was still seeking.
                    if (this.autoPauseTimeout > 0 && this.settings.autoPause < AUTO_PAUSE_INDEFINITE) {
                        this.autoPauseTimeoutId = window.setTimeout(() => {
                            this.video.play();
                            this.autoPauseTimeout = 0;
                        }, this.autoPauseTimeout);
                    }
                });
            }
        },
        cancelAutoPlay() {
            window.clearTimeout(this.autoPauseTimeoutId);
            this.autoPauseTimeout = 0;
        },
    },
    watch: {
        'settings.playbackRate'(rate) {
            this.video.playbackRate = rate;
        },
        'settings.muteVideo'(mute) {
            this.video.muted = mute;
        },
        urlParams: {
            deep: true,
            handler(params) {
                UrlParams.set(params);
            },
        },
        videoPopout(popout) {
            // When the popout is open, no delete event handler is active in the parent
            // window any more but the user should still be able to delete annotations
            // selected in the timeline.
            if (popout) {
                Keyboard.on('Delete', this.deleteSelectedAnnotationsOrKeyframes, 0, this.listenerSet);
            } else {
                Keyboard.off('Delete', this.deleteSelectedAnnotationsOrKeyframes, 0, this.listenerSet);
            }
        },
    },
    created() {
        let shapes = biigle.$require('annotations.shapes');
        let map = {};
        Object.keys(shapes).forEach((id) => {
            map[shapes[id]] = parseInt(id);
        });
        this.shapes = map;
        this.video = document.createElement('video');
        this.videoId = biigle.$require('videos.id');
        this.volumeId = biigle.$require('videos.volumeId');
        this.videoIds = this.initVideoIds(biigle.$require('videos.videoIds'));
        this.videoFileUri = biigle.$require('videos.videoFileUri');
        this.canEdit = biigle.$require('videos.isEditor');
        this.canForce = biigle.$require('videos.isExpert');
        this.labelTrees = biigle.$require('videos.labelTrees');
        this.errors = biigle.$require('videos.errors');
        this.user = biigle.$require('videos.user');
        this.videoFilenames = biigle.$require('videos.videoFilenames');
        this.projectIds = biigle.$require('videos.projectIds');
        this.annotationGuidelines = biigle.$require('videos.annotationGuidelines')
            .map(g => new AnnotationGuideline(g, shapes));
        this.mustUseAnnotationGuideline = biigle.$require('videos.mustUseAnnotationGuideline');

        this.restoreUrlParams();
        this.video.muted = this.settings.muteVideo;
        this.video.preload = 'auto';
        this.video.addEventListener('error', (e) => {
            if (this.attemptWithCors) {
                return;
            }

            if (e.target.error.code === MediaError.MEDIA_ERR_SRC_NOT_SUPPORTED) {
                if (e.target.error.message.startsWith('404') || e.target.error.message.startsWith('403')) {
                    Messages.danger('Unable to access the video file.');
                } else {
                    Messages.danger('The video file could not be accessed or the codec is not supported by your browser.');
                }
            } else if (e.target.error.code !== MediaError.MEDIA_ERR_ABORTED) {
                Messages.danger('Error while loading video file.');
            }
        });
        this.video.addEventListener('seeked', this.handleVideoSeeked);
        this.video.addEventListener('pause', this.updateVideoUrlParams);
        this.video.addEventListener('seeked', this.updateVideoUrlParams);


        if (Settings.has('openTab')) {
            this.openTab = Settings.get('openTab');
        }

        if (this.canEdit) {
            this.initializeEcho();
        }

        if ("requestVideoFrameCallback" in HTMLVideoElement.prototype) {
            this.supportsJumpByFrame = true;
        }

        Keyboard.on('control+k', this.openSidebarLabels, 0, this.listenerSet);
        Keyboard.on('C', this.selectLastAnnotation, 0, this.listenerSet);
        Keyboard.on(' ', this.togglePlaying, 0, this.listenerSet);

        window.addEventListener('beforeunload', () => {
            if (this.videoPopout && !this.videoPopout.closed) {
                this.videoPopout.close();
            }
        });

        this.initLabelBot();
    },
    mounted() {
        // Wait for the sub-components to register their event listeners before
        // loading the video.
        this.loadVideo(this.videoId);
    },
};
</script>
