<script>
import Keyboard from '@/core/keyboard.js';
import PowerToggle from '@/core/components/powerToggle.vue';
import ShortcutsButton from '@/annotations/components/shortcutsButton.vue';
import ScreenshotButton from '@/annotations/components/screenshotButton.vue';
import Settings from '../stores/settings.js';
import {TIMEOUTS} from '@/annotations/components/labelbotPopup.vue';
import {
    LABEL_TOOLTIP_MODES,
    normalizeLabelTooltipMode,
} from '@/annotations/utils.js';

// Determines the maximum number of configurable seconds for the auto pause option.
// The max is this value -1. If this value is reached, playback should not resume at all
// after an auto pause.
export const AUTO_PAUSE_INDEFINITE = 11;

export default {
    template: '#settings-tab-template',
    emits: ['update'],
    components: {
        powerToggle: PowerToggle,
        screenshotButton: ScreenshotButton,
        shortcutsButton: ShortcutsButton
    },
    props: {
        supportsJumpByFrame: {
            type: Boolean,
            default: false,
        },
        crossOriginError: {
            type: Boolean,
            default: false,
        },
        videoFilenames: {
            type: Array,
            default: () => []
        },
        currentId: {
            type: Number,
            default: -1,
        },
        map: {
            type: Object,
            default: null,
        },
        ids: {
            type: Array,
            default: () => []
        }
    },
    data() {
        return {
            restoreKeys: [
                'annotationOpacity',
                'showMinimap',
                'autoplayDraw',
                'autoPause',
                'showLabelTooltip',
                'showMousePosition',
                'showProgressIndicator',
                'showThumbnailPreview',
                'showMaxN',
                'enableJumpByFrame',
                'jumpStep',
                'muteVideo',
                'singleAnnotation',
                'labelbotTimeout',
                'draftAnnotationUsesLabelColor',
            ],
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
            showMaxN: true,
            enableJumpByFrame: false,
            muteVideo: true,
            singleAnnotation: false,
            autoPauseMax: AUTO_PAUSE_INDEFINITE,
            labelbotTimeout: TIMEOUTS.length - 1, // off
            labelbotTimeoutMax: TIMEOUTS.length - 1,
            draftAnnotationUsesLabelColor: true,
        };
    },
    computed: {
        jumpByFrameNotSupported() {
            return !this.supportsJumpByFrame;
        },
        autoPauseText() {
            const value = parseInt(this.autoPause);
            if (value === 0) {
                return 'off';
            } else if (value === AUTO_PAUSE_INDEFINITE) {
                return 'pause';
            }

            return value + ' s';
        },
        labelbotTimeoutValue() {
            return TIMEOUTS[this.labelbotTimeout];
        },
        labelTooltipModes() {
            return Object.values(LABEL_TOOLTIP_MODES);
        },
    },
    methods: {
        handleShowMinimap() {
            this.showMinimap = true;
        },
        handleHideMinimap() {
            this.showMinimap = false;
        },
        handleShowMousePosition() {
            this.showMousePosition = true;
        },
        handleHideMousePosition() {
            this.showMousePosition = false;
        },
        handleShowProgressIndicator() {
            this.showProgressIndicator = true;
        },
        handleHideProgressIndicator() {
            this.showProgressIndicator = false;
        },
        handleShowThumbnailPreview() {
            this.showThumbnailPreview = true;
        },
        handleHideThumbnailPreview() {
            this.showThumbnailPreview = false;
        },
        handleShowMaxN() {
            this.showMaxN = true;
        },
        handleHideMaxN() {
            this.showMaxN = false;
        },
        handleEnableJumpByFrame() {
            this.enableJumpByFrame = true;
        },
        handleDisableJumpByFrame() {
            this.enableJumpByFrame = false;
        },
        handleMuteVideo() {
            this.muteVideo = true;
        },
        handleUnmuteVideo() {
            this.muteVideo = false;
        },
        handleSingleAnnotation() {
            this.singleAnnotation = true;
        },
        handleDisableSingleAnnotation() {
            this.singleAnnotation = false;
        },
        toggleAnnotationOpacity() {
            if (this.annotationOpacity > 0) {
                this.annotationOpacity = 0;
            } else {
                this.annotationOpacity = 1;
            }
        },
        showDraftAnnotationUsesLabelColor() {
            this.draftAnnotationUsesLabelColor = true;
        },
        hideDraftAnnotationUsesLabelColor() {
            this.draftAnnotationUsesLabelColor = false;
        }
    },
    watch: {
        annotationOpacity(value) {
            value = parseFloat(value);
            if (!isNaN(value)) {
                this.$emit('update', 'annotationOpacity', value);
                Settings.set('annotationOpacity', value);
            }
        },
        labelbotTimeout(index) {
            index = parseInt(index);
            this.$emit('update', 'labelbotTimeout', index);
            Settings.set('labelbotTimeout', index);
        },
        showMinimap(show) {
            this.$emit('update', 'showMinimap', show);
            Settings.set('showMinimap', show);
        },
        autoplayDraw(value) {
            value = parseFloat(value);
            this.$emit('update', 'autoplayDraw', value);
            Settings.set('autoplayDraw', value);
        },
        autoPause(value) {
            value = parseInt(value);
            this.$emit('update', 'autoPause', value);
            Settings.set('autoPause', value);
        },
        showLabelTooltip(mode) {
            mode = normalizeLabelTooltipMode(mode);
            this.$emit('update', 'showLabelTooltip', mode);
            Settings.set('showLabelTooltip', mode);
        },
        showMousePosition(show) {
            this.$emit('update', 'showMousePosition', show);
            Settings.set('showMousePosition', show);
        },
        playbackRate(value) {
            value = parseFloat(value);
            if (!isNaN(value)) {
                this.$emit('update', 'playbackRate', value);
            }
        },
        jumpStep(value) {
            value = parseFloat(value);
            this.$emit('update', 'jumpStep', value);
            Settings.set('jumpStep', value);
        },
        showProgressIndicator(show) {
            this.$emit('update', 'showProgressIndicator', show);
            Settings.set('showProgressIndicator', show);
        },
        showThumbnailPreview(show) {
            this.$emit('update', 'showThumbnailPreview', show);
            Settings.set('showThumbnailPreview', show);
        },
        showMaxN(show) {
            this.$emit('update', 'showMaxN', show);
            Settings.set('showMaxN', show);
        },
        enableJumpByFrame(show) {
            this.$emit('update', 'enableJumpByFrame', show);
            Settings.set('enableJumpByFrame', show);
        },
        muteVideo(show) {
            this.$emit('update', 'muteVideo', show);
            Settings.set('muteVideo', show);
        },
        singleAnnotation(show) {
            this.$emit('update', 'singleAnnotation', show);
            Settings.set('singleAnnotation', show);
        },
        draftAnnotationUsesLabelColor(show) {
            this.$emit('update', 'draftAnnotationUsesLabelColor', show);
            Settings.set('draftAnnotationUsesLabelColor', show);
        },
    },
    created() {
        this.restoreKeys.forEach((key) => {
            this[key] = key === 'showLabelTooltip'
                ? normalizeLabelTooltipMode(Settings.get(key))
                : Settings.get(key);
        });

        Keyboard.on('o', this.toggleAnnotationOpacity);
    },
};
</script>
