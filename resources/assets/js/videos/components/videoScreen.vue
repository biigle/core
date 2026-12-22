<template>
    <div class="video-screen" :style="styleObject">
        <minimap
            v-if="showMinimap && !hasError"
            :extent="extent"
            ></minimap>
        <label-tooltip
            :features="hoveredFeatures"
            :show="showTooltip"
            :position="mousePosition"
            ></label-tooltip>
        <persistent-label-tooltips
            v-if="mapReadyRevision"
            :annotation-source="annotationSource"
            :map="map"
            :mode="showLabelTooltip"
            :opacity="annotationOpacity"
            ></persistent-label-tooltips>
        <div class="controls">
            <div v-if="showPrevNext" class="btn-group">
                <control-button
                    icon="fa-step-backward"
                    :title="labelbotHasPendingRequests
                        ? 'Can\'t change video while LabelBOT is computing'
                        : (enableJumpByFrame
                            ? 'Previous video 𝗦𝗵𝗶𝗳𝘁+𝗟𝗲𝗳𝘁 𝗮𝗿𝗿𝗼𝘄'
                            : 'Previous video 𝗟𝗲𝗳𝘁 𝗮𝗿𝗿𝗼𝘄')"
                    :disabled="labelbotHasPendingRequests"
                    @click="emitPrevious"
                    ></control-button>
                <control-button
                    icon="fa-step-forward"
                    :title="labelbotHasPendingRequests
                        ? 'Can\'t change video while LabelBOT is computing'
                        : (enableJumpByFrame
                            ? 'Next video 𝗦𝗵𝗶𝗳𝘁+𝗥𝗶𝗴𝗵𝘁 𝗮𝗿𝗿𝗼𝘄'
                            : 'Next video 𝗥𝗶𝗴𝗵𝘁 𝗮𝗿𝗿𝗼𝘄')"
                    :disabled="labelbotHasPendingRequests"
                    @click="emitNext"
                    ></control-button>
            </div>
            <div class="btn-group">
                <control-button
                    v-if="jumpStep != 0"
                    :disabled="seeking || labelbotHasPendingRequests || null"
                    icon="fa-backward"
                    :title="labelbotHasPendingRequests
                        ? 'Can\'t seek while LabelBOT is computing'
                        : jumpBackwardMessage"
                    @click="jumpBackward"
                    ></control-button>
                <control-button
                    v-if="enableJumpByFrame"
                    :disabled="seeking || labelbotHasPendingRequests || null"
                    icon="fa-caret-square-left"
                    :title="labelbotHasPendingRequests
                        ? 'Can\'t seek while LabelBOT is computing'
                        : 'Previous frame 𝗟𝗲𝗳𝘁 𝗮𝗿𝗿𝗼𝘄'"
                    v-on:click="emitPreviousFrame"
                    ></control-button>
                <timer-button
                    v-if="autoPauseTimeout"
                    :timeout="autoPauseTimeout"
                    title="Cancel auto-play 𝗦𝗽𝗮𝗰𝗲𝗯𝗮𝗿"
                    @click="emitCancelAutoPlay"
                    ></timer-button>
                <control-button
                    v-else-if="playing"
                    icon="fa-pause"
                    title="Pause 𝗦𝗽𝗮𝗰𝗲𝗯𝗮𝗿"
                    :disabled="hasError || null"
                    @click="pause"
                    ></control-button>
                <control-button
                    v-else
                    icon="fa-play"
                    :title="labelbotHasPendingRequests
                        ? 'Can\'t play the video while LabelBOT is computing'
                        : 'Play 𝗦𝗽𝗮𝗰𝗲𝗯𝗮𝗿'"
                    :disabled="hasError || labelbotHasPendingRequests || null"
                    @click="play"
                    ></control-button>
                <control-button
                    v-if="enableJumpByFrame"
                    :disabled="seeking || labelbotHasPendingRequests || null"
                    icon="fa-caret-square-right"
                    :title="labelbotHasPendingRequests
                        ? 'Can\'t seek while LabelBOT is computing'
                        : 'Next frame 𝗥𝗶𝗴𝗵𝘁 𝗮𝗿𝗿𝗼𝘄'"
                    v-on:click="emitNextFrame"
                    ></control-button>
                <control-button
                    v-if="jumpStep!=0"
                    :disabled="seeking || labelbotHasPendingRequests || null"
                    icon="fa-forward"
                    :title="labelbotHasPendingRequests
                        ? 'Can\'t seek while LabelBOT is computing'
                        : jumpForwardMessage"
                    @click="jumpForward"
                    ></control-button>
            </div>
            <div v-if="canAdd" class="btn-group">
                <control-button
                    icon="icon-point"
                    :title="getShapeToolTitle('Point', (singleAnnotation ? 'Set a point'  : 'Start a point annotation') + ' 𝗔')"
                    :hover="false"
                    :open="isDrawingPoint"
                    :active="isDrawingPoint"
                    :disabled="hasError || !isShapeAllowed('Point') || null"
                    @click="drawPoint"
                    v-slot="{onActive}"
                    >
                        <control-button
                            v-if="singleAnnotation"
                            icon="fa-check"
                            title="Disable the single-frame annotation option to create multi-frame annotations"
                            :disabled="true"
                            ></control-button>
                        <control-button
                            v-else
                            icon="fa-check"
                            title="Finish the point annotation 𝗘𝗻𝘁𝗲𝗿"
                            :disabled="cantFinishDrawAnnotation || null"
                            @click="finishDrawAnnotation"
                            @active="onActive"
                            ></control-button>
                        <control-button
                            v-if="singleAnnotation"
                            icon="fa-project-diagram"
                            title="Disable the single-frame annotation option to track annotations"
                            :disabled="true"
                            ></control-button>
                        <control-button
                            v-else
                            icon="fa-project-diagram"
                            title="Finish and track the point annotation"
                            :disabled="(cantFinishTrackAnnotation || disableJobTracking) || null"
                            :loading="disableJobTracking"
                            @click="finishTrackAnnotation"
                            @active="onActive"
                            ></control-button>
                </control-button>
                <control-button
                    v-if="onlyAlignedRectangleAllowed"
                    icon="icon-alignedrectangle"
                    :title="getShapeToolTitle('AlignedRectangle', (singleAnnotation ? 'Draw an aligned rectangle' : 'Start an aligned rectangle annotation') + ' 𝗦𝗵𝗶𝗳𝘁+𝗦')"
                    :open="isDrawingAlignedRectangle"
                    :active="isDrawingAlignedRectangle"
                    :disabled="hasError || !isShapeAllowed('AlignedRectangle') || null"
                    @click="drawAlignedRectangle"
                    v-slot="{onActive}"
                    >
                        <template v-if="singleAnnotation">
                            <control-button
                                v-if="isDrawingAlignedRectangle"
                                icon="fa-check"
                                title="Disable the single-frame annotation option to create multi-frame annotations"
                                :disabled="true"
                                ></control-button>
                        </template>
                        <template v-else>
                            <control-button
                                v-if="isDrawingAlignedRectangle"
                                icon="fa-check"
                                title="Finish the rectangle annotation 𝗘𝗻𝘁𝗲𝗿"
                                :disabled="cantFinishDrawAnnotation || null"
                                @click="finishDrawAnnotation"
                                @active="onActive"
                                ></control-button>
                        </template>
                </control-button>
                <control-button
                    v-else
                    icon="icon-rectangle"
                    :title="getShapeToolTitle('Rectangle', (singleAnnotation ? 'Draw a rectangle' : 'Start a rectangle annotation') + ' 𝗦')"
                    :open="isDrawingRectangle || isDrawingAlignedRectangle"
                    :active="isDrawingRectangle"
                    :disabled="hasError || !isShapeAllowed('Rectangle') || null"
                    @click="drawRectangle"
                    v-slot="{onActive}"
                    >
                        <template v-if="singleAnnotation">
                            <control-button
                                v-if="isDrawingRectangle || isDrawingAlignedRectangle"
                                icon="fa-check"
                                title="Disable the single-frame annotation option to create multi-frame annotations"
                                :disabled="true"
                                ></control-button>
                        </template>
                        <template v-else>
                            <control-button
                                v-if="isDrawingRectangle || isDrawingAlignedRectangle"
                                icon="fa-check"
                                title="Finish the rectangle annotation 𝗘𝗻𝘁𝗲𝗿"
                                :disabled="cantFinishDrawAnnotation || null"
                                @click="finishDrawAnnotation"
                                @active="onActive"
                                ></control-button>
                        </template>
                        <control-button
                            icon="icon-alignedrectangle"
                            :title="getShapeToolTitle('AlignedRectangle', (singleAnnotation ? 'Draw an aligned rectangle' : 'Start an aligned rectangle annotation') + ' 𝗦𝗵𝗶𝗳𝘁+𝗦')"
                            :active="isDrawingAlignedRectangle"
                            :disabled="!isShapeAllowed('AlignedRectangle') || null"
                            @click="drawAlignedRectangle"
                            @active="onActive"
                            ></control-button>
                </control-button>
                <control-button
                    icon="icon-circle"
                    :title="getShapeToolTitle('Circle', (singleAnnotation ? 'Draw a circle' : 'Start a circle annotation') + ' 𝗗')"
                    :hover="false"
                    :open="isDrawingCircle"
                    :active="isDrawingCircle"
                    :disabled="hasError || !isShapeAllowed('Circle') || null"
                    @click="drawCircle"
                    v-slot="{onActive}"
                    >
                        <control-button
                            v-if="singleAnnotation"
                            icon="fa-check"
                            title="Disable the single-frame annotation option to create multi-frame annotations"
                            :disabled="true"
                            ></control-button>
                        <control-button
                            v-else
                            icon="fa-check"
                            title="Finish the circle annotation 𝗘𝗻𝘁𝗲𝗿"
                            :disabled="cantFinishDrawAnnotation || null"
                            @click="finishDrawAnnotation"
                            @active="onActive"
                            ></control-button>
                        <control-button
                            v-if="singleAnnotation"
                            icon="fa-project-diagram"
                            title="Disable the single-frame annotation option to track annotations"
                            :disabled="true"
                            ></control-button>
                        <control-button
                            v-else
                            icon="fa-project-diagram"
                            title="Finish and track the circle annotation"
                            :disabled="(cantFinishTrackAnnotation || disableJobTracking) || null"
                            :loading="disableJobTracking"
                            @click="finishTrackAnnotation"
                            @active="onActive"
                            ></control-button>
                </control-button>
                <control-button
                    icon="icon-linestring"
                    :title="getShapeToolTitle('LineString', (singleAnnotation ? 'Draw a line string' : 'Start a line annotation') + ' 𝗙')"
                    :hover="false"
                    :open="isDrawingLineString"
                    :active="isDrawingLineString"
                    :disabled="hasError || !isShapeAllowed('LineString') || null"
                    @click="drawLineString"
                    v-slot="{onActive}"
                    >
                        <control-button
                            v-if="singleAnnotation"
                            icon="fa-check"
                            title="Disable the single-frame annotation option to create multi-frame annotations"
                            :disabled="true"
                            ></control-button>
                        <control-button
                            v-else
                            icon="fa-check"
                            title="Finish the line annotation 𝗘𝗻𝘁𝗲𝗿"
                            :disabled="cantFinishDrawAnnotation || null"
                            @click="finishDrawAnnotation"
                            @active="onActive"
                            ></control-button>
                </control-button>
                <control-button
                    icon="icon-polygon"
                    :title="getShapeToolTitle('Polygon', (singleAnnotation ? 'Draw a polygon' : 'Start a polygon annotation') + ' 𝗚')"
                    :open="isDrawingPolygon"
                    :active="isDrawingPolygon"
                    :disabled="hasError || !isShapeAllowed('Polygon') || null"
                    @click="drawPolygon"
                    v-slot="{onActive}"
                    >
                        <template v-if="singleAnnotation">
                            <control-button
                                v-if="(isDrawingPolygon || isUsingPolygonBrush || isDrawingMagicWand)"
                                icon="fa-check"
                                title="Disable the single-frame annotation option to create multi-frame annotations"
                                :disabled="true"
                                ></control-button>
                        </template>
                        <template v-else>
                            <control-button
                                v-if="(isDrawingPolygon || isUsingPolygonBrush || isDrawingMagicWand)"
                                icon="fa-check"
                                title="Finish the polygon annotation 𝗘𝗻𝘁𝗲𝗿"
                                :disabled="cantFinishDrawAnnotation || null"
                                @click="finishDrawAnnotation"
                                @active="onActive"
                                ></control-button>
                        </template>
                        <control-button
                            icon="fa-paint-brush"
                            :title="getShapeToolTitle('Polygon', 'Draw a polygon using the brush tool 𝗘')"
                            :active="isUsingPolygonBrush"
                            :disabled="!isShapeAllowed('Polygon') || null"
                            @click="togglePolygonBrush"
                            @active="onActive"
                            ></control-button>
                        <control-button
                            icon="fa-eraser"
                            title="Modify selected polygons using the eraser tool 𝗥"
                            :active="isUsingPolygonEraser"
                            @click="togglePolygonEraser"
                            @active="onActive"
                            ></control-button>
                        <control-button
                            icon="fa-fill-drip"
                            title="Modify selected polygons using the fill tool 𝗧"
                            :active="isUsingPolygonFill"
                            @click="togglePolygonFill"
                            @active="onActive"
                            ></control-button>
                        <control-button
                            icon="fa-magic"
                            :title="getShapeToolTitle('Polygon', 'Draw a polygon using the magic wand tool 𝗦𝗵𝗶𝗳𝘁+𝗚')"
                            :active="isDrawingMagicWand"
                            :disabled="!isShapeAllowed('Polygon') || null"
                            @click="drawMagicWand"
                            @active="onActive"
                            ></control-button>
                </control-button>
                <control-button
                    icon="icon-wholeframe"
                    :title="getShapeToolTitle('WholeFrame', (singleAnnotation ? 'Create a whole frame annotation' : 'Start a whole frame annotation') + ' 𝗛')"
                    :hover="false"
                    :open="isDrawingWholeFrame"
                    :active="isDrawingWholeFrame"
                    :disabled="hasError || !isShapeAllowed('WholeFrame') || null"
                    @click="drawWholeFrame"
                    v-slot="{onActive}"
                    >
                        <control-button
                            v-if="singleAnnotation"
                            icon="fa-check"
                            title="Disable the single-frame annotation option to create multi-frame annotations"
                            :disabled="true"
                            ></control-button>
                        <control-button
                            v-else
                            icon="fa-check"
                            title="Finish the whole frame annotation 𝗘𝗻𝘁𝗲𝗿"
                            :disabled="cantFinishDrawAnnotation || null"
                            @click="finishDrawAnnotation"
                            @active="onActive"
                            ></control-button>
                </control-button>
            </div>
            <div v-if="showModifyBar" class="btn-group">
                <control-button
                    v-if="canModify"
                    icon="fa-tag"
                    title="Attach the currently selected label to existing annotations 𝗟"
                    :active="isAttaching"
                    :disabled="(hasNoSelectedLabel || hasError) || null"
                    @click="toggleAttaching"
                    v-slot="{onActive}"
                    >
                        <control-button
                            icon="fa-sync-alt"
                            title="Swap the most recent label of an existing annotation with the currently selected one 𝗦𝗵𝗶𝗳𝘁+𝗟"
                            :active="isSwapping"
                            :disabled="(hasNoSelectedLabel || hasError) || null"
                            @click="toggleSwapping"
                            @active="onActive"
                            ></control-button>
                        <control-button
                            v-if="canForce"
                            icon="fa-sync-alt"
                            class="control-button--danger control-button--force-swap"
                            title="Force-swap the most recent label of an existing annotation (even of another user) with the currently selected one"
                            :active="isForceSwapping"
                            :disabled="(hasNoSelectedLabel || hasError) || null"
                            v-on:click="toggleForceSwapping"
                            v-on:active="onActive"
                            ></control-button>
                    </control-button>
                <control-button
                    v-if="canModify"
                    icon="fa-arrows-alt"
                    title="Move selected annotations 𝗠"
                    :active="isTranslating"
                    :disabled="hasError || null"
                    @click="toggleTranslating"
                    ></control-button>
                <control-button
                    v-if="canModify"
                    icon="fa-link"
                    title="Link selected annotations"
                    :disabled="(cannotLinkAnnotations || hasError) || null"
                    @click="emitLinkAnnotations"
                    ></control-button>
                <control-button
                    v-if="canModify"
                    icon="fa-unlink"
                    title="Split selected annotation"
                    :disabled="(cannotSplitAnnotation || hasError) || null"
                    @click="emitSplitAnnotation"
                    ></control-button>
                <control-button
                    v-if="canDelete"
                    icon="fa-trash"
                    class="control-button--danger"
                    title="Delete selected annotations/keyframes 𝗗𝗲𝗹𝗲𝘁𝗲"
                    :disabled="(hasNoSelectedAnnotations || hasError) || null"
                    @click="emitDelete"
                    ></control-button>
            </div>
        </div>
        <div class="indicators indicators--left">
            <mouse-position-indicator
                v-if="showMousePosition"
                :position="mousePositionImageCoordinates"
                ></mouse-position-indicator>
        </div>
        <div class="indicators indicators--right">
            <label-indicator
                v-if="selectedLabel"
                :label="selectedLabel"
                :guideline="annotationGuideline"
                ></label-indicator>
            <labelbot-indicator v-show="labelbotIsActive" :labelbot-state="labelbotState"></labelbot-indicator>
        </div>
        <labelbot-popup
            v-for="annotation in labelbotOverlays"
            :key="annotation.id ?? annotation.feature.ol_uid"
            :focused-popup-key="focusedPopupKey"
            :annotation="annotation"
            :feature="annotation.id ? annotationSource.getFeatureById(annotation.id) : null"
            :line-source="labelbotSource"
            :map="map"
            :timeout="labelbotTimeout"
            :guideline="annotationGuideline"
            @create-restored-labelbot-annotation="createRestoredLabelbotAnnotation"
            @update="updateLabelbotLabel"
            @close="closeLabelbotPopup"
            @delete="handleDeleteLabelbotAnnotation"
            @focus="handleLabelbotPopupFocused"
        ></labelbot-popup>
    </div>
</template>

<script>
import AnnotationGuideline from '@/core/models/AnnotationGuideline.js';
import AnnotationPlayback from './videoScreen/annotationPlayback.vue';
import Collection from '@biigle/ol/Collection';
import ControlButton from '@/annotations/components/controlButton.vue';
import DrawInteractions from './videoScreen/drawInteractions.vue';
import Indicators from './videoScreen/indicators.vue';
import Keyboard from '@/core/keyboard.js';
import LabelIndicator from '@/annotations/components/labelIndicator.vue';
import LabelBot from '@/annotations/components/annotationCanvas/labelBot.vue';
import Map from '@biigle/ol/Map';
import Minimap from '@/annotations/components/minimap.vue';
import ModifyInteractions from './videoScreen/modifyInteractions.vue';
import PolygonBrushInteractions from './videoScreen/polygonBrushInteractions.vue';
import PopoutControl from '../ol/PopoutControl.js';
import SelectInteraction from '@biigle/ol/interaction/Select';
import Styles from '@/annotations/stores/styles.js';
import TimerButton from './timerButton.vue';
import Tooltips from './videoScreen/tooltips.vue';
import VectorLayer from '@biigle/ol/layer/Vector';
import VectorSource from '@biigle/ol/source/Vector';
import VideoPlayback from './videoScreen/videoPlayback.vue';
import ZoomControl from '@biigle/ol/control/Zoom';
import ZoomToExtentControl from '@biigle/ol/control/ZoomToExtent';
import ZoomToNativeControl from '@/annotations/ol/ZoomToNativeControl.js';
import {click as clickCondition} from '@biigle/ol/events/condition';
import {containsCoordinate} from '@biigle/ol/extent';
import {defaults as defaultInteractions} from '@biigle/ol/interaction';
import {getGuidelineShape, INTERACTION_MODE_SHAPES} from '../utils.js';
import {markRaw} from 'vue';
import {LABEL_TOOLTIP_MODES} from '@/annotations/utils.js';

export default {
    emits: [
        'moveend',
        'next',
        'previous',
        'select',
        'track',
        'popout',
        'initMap',
        'cancel-auto-play',
        'start-playing',
        'create-restored-labelbot-annotation',
    ],
    mixins: [
        VideoPlayback,
        AnnotationPlayback,
        DrawInteractions,
        ModifyInteractions,
        Tooltips,
        Indicators,
        PolygonBrushInteractions,
        LabelBot,
    ],
    components: {
        controlButton: ControlButton,
        minimap: Minimap,
        labelIndicator: LabelIndicator,
        timerButton: TimerButton,
    },
    props: {
        annotations: {
            required: true,
            type: Array,
        },
        // This is required to update annotations reliably in the video popout.
        // Objects from the main window cannot be watched from the popout.
        annotationRevision: {
            required: true,
            type: Number,
        },
        annotationOpacity: {
            type: Number,
            default: 1.0,
        },
        autoplayDraw: {
            type: Number,
            default: 0,
        },
        jumpStep: {
            type: Number,
            default: 5.0,
        },
        canAdd: {
            type: Boolean,
            default: false,
        },
        canModify: {
            type: Boolean,
            default: false,
        },
        canDelete: {
            type: Boolean,
            default: false,
        },
        canForce: {
            type: Boolean,
            default: false,
        },
        initialCenter: {
            type: Array,
            default() {
                return [0, 0];
            },
        },
        initialResolution: {
            type: Number,
            default: 0,
        },
        listenerSet: {
            type: String,
            default: 'default',
        },
        selectedAnnotations: {
            type: Array,
            default() {
                return [];
            },
        },
        selectedLabel: {
            type: Object,
        },
        annotationGuideline: {
            validator: AnnotationGuideline.validate,
            default: null,
        },
        showLabelTooltip: {
            type: String,
            default: LABEL_TOOLTIP_MODES.OFF,
        },
        showMinimap: {
            type: Boolean,
            default: true,
        },
        singleAnnotation: {
            type: Boolean,
            default: false,
        },
        showMousePosition: {
            type: Boolean,
            default: true,
        },
        video: {
            required: true,
            validator(value) {
                // In case of a popup window, the video may be a HTMLVideoElement of a
                // different context which would fail a simple "type: HTMLVideoElement"
                // check. We do the type check here and have a fallback based on the
                // constructor name for the popup.
                return value instanceof HTMLVideoElement || value.constructor.name === 'HTMLVideoElement';
            },
        },
        heightOffset: {
            type: Number,
            default: 0,
        },
        showPrevNext: {
            type: Boolean,
            default: true,
        },
        hasError: {
            type: Boolean,
            default: false,
        },
        seeking: {
            type: Boolean,
            default: false,
        },
        reachedTrackedAnnotationLimit: {
            type: Boolean,
            default: false,
        },
        enableJumpByFrame: {
            type: Boolean,
            default: false,
        },
        showOpenPopoutButton: {
            type: Boolean,
            default: false,
        },
        showClosePopoutButton: {
            type: Boolean,
            default: false,
        },
        autoPauseTimeout: {
            type: Number,
            default: 0,
        },
        draftAnnotationUsesLabelColor: {
            type: Boolean,
            default: false,
        },
    },
    data() {
        return {
            interactionMode: 'default',
            // Mouse position in OpenLayers coordinates.
            mousePosition: [0, 0],
            mapReadyRevision: 0,
            map: null,
            keyboardOffCallbacks: [],
        };
    },
    computed: {
        showModifyBar() {
            return this.canModify || this.canDelete;
        },
        hasSelectedAnnotations() {
            return this.selectedAnnotations.length > 0;
        },
        hasNoSelectedAnnotations() {
            return !this.hasSelectedAnnotations;
        },
        isDefaultInteractionMode() {
            return this.interactionMode === 'default';
        },
        // The shape of the current interaction mode as used by the annotation guideline
        // (if any).
        interactionModeShape() {
            return getGuidelineShape(this.interactionMode);
        },
        // The aligned rectangle tool replaces the disabled rectangle tool in this case
        // so it is not hidden in the sub controls. Only the guideline is checked and
        // not the selected label so the buttons don't swap when a label is selected.
        onlyAlignedRectangleAllowed() {
            const guideline = this.annotationGuideline;

            return !!guideline
                && guideline.allowsShape('AlignedRectangle')
                && !guideline.allowsShape('Rectangle');
        },
        styleObject() {
            if (this.heightOffset !== 0) {
                return `height: calc(65% + ${this.heightOffset}px);`;
            }

            return '';
        },
        disableJobTracking() {
            return this.reachedTrackedAnnotationLimit;
        },
        jumpBackwardMessage() {
            return `Rewind video by ${this.jumpStep} s 𝗖𝘁𝗿𝗹+𝗟𝗲𝗳𝘁 𝗮𝗿𝗿𝗼𝘄`;
        },
        jumpForwardMessage() {
            return `Advance video by ${this.jumpStep} s 𝗖𝘁𝗿𝗹+𝗥𝗶𝗴𝗵𝘁 𝗮𝗿𝗿𝗼𝘄`;
        },
    },
    methods: {
        createMap() {
            let control = new ZoomToExtentControl({
                tipLabel: 'Zoom to show whole video',
                // fontawesome compress icon
                label: '\uf066'
            });

            this.keyboardOn('-', control.handleZoomToExtent.bind(control), 0, this.listenerSet);

            let map = new Map({
                controls: [
                    new ZoomControl(),
                    control,
                ],
                interactions: defaultInteractions({
                    altShiftDragRotate: false,
                    doubleClickZoom: false,
                    keyboard: false,
                    shiftDragZoom: false,
                    pinchRotate: false,
                    pinchZoom: true,
                }),
            });

            control = new ZoomToNativeControl({
                // fontawesome expand icon
                label: '\uf065'
            });

            this.keyboardOn('+', control.zoomToNative.bind(control), 0, this.listenerSet);

            map.addControl(control);

            if (this.showOpenPopoutButton) {
                control =  new PopoutControl({
                    // FontAwesome expand-alt
                    icon: '\uf424',
                    title: 'Move the video to a separate window',
                });
                control.on('click', this.handlePopout);
                map.addControl(control);
            } else if (this.showClosePopoutButton) {
                control =  new PopoutControl({
                    // FontAwesome compress-alt
                    icon: '\uf422',
                    title: 'Merge video with the main window',
                });
                control.on('click', this.handlePopout);
                map.addControl(control);
            }

            return map;
        },
        initLayersAndInteractions(map) {
            this.annotationFeatures = new Collection();

            this.annotationSource = new VectorSource({
                features: this.annotationFeatures,
            });

            this.annotationLayer = new VectorLayer({
                source: this.annotationSource,
                updateWhileAnimating: true,
                updateWhileInteracting: true,
                style: Styles.features,
                opacity: this.annotationOpacity,
                name: 'annotations',
            });

            this.selectInteraction = new SelectInteraction({
                condition: clickCondition,
                style: Styles.highlight,
                layers: [this.annotationLayer],
                multi: true,
            });

            this.selectedFeatures = this.selectInteraction.getFeatures();
            this.selectInteraction.on('select', this.handleFeatureSelect);

            map.addLayer(this.annotationLayer);
            map.addInteraction(this.selectInteraction);
        },

        resetInteractionMode() {
            this.interactionMode = 'default';
        },
        extractAnnotationFromFeature(feature) {
            return feature.get('annotation');
        },
        handleFeatureSelect(e) {
            let selected = this.selectInteraction.getFeatures()
                .getArray()
                .map(this.extractAnnotationFromFeature);

            let deselected;

            if (e.mapBrowserEvent.originalEvent.shiftKey) {
                deselected = e.deselected.map(this.extractAnnotationFromFeature);
            } else {
                // This must also include annotations from different frames.
                // See: https://github.com/biigle/core/issues/552.
                deselected = this.annotations
                    .filter(a => a.isSelected)
                    .filter(a => !selected.includes(a));
            }

            this.$emit('select', selected, deselected, this.video.currentTime);
        },
        updateMousePosition(e) {
            this.mousePosition = e.coordinate;
        },
        emitTrack() {
            this.$emit('track');
        },
        emitMoveend(e) {
            let view = e.target.getView();
            this.$emit('moveend', view.getCenter(), view.getResolution());
        },
        initInitialCenterAndResolution(map) {
            let view = map.getView();
            if (this.initialResolution !==0) {
                view.setResolution(Math.min(view.getMaxResolution(), Math.max(view.getMinResolution(), this.initialResolution)));
            }

            if ((this.initialCenter[0] !== 0 || this.initialCenter[1] !== 0) && containsCoordinate(this.extent, this.initialCenter)) {
                view.setCenter(this.initialCenter);
            }
        },
        updateSize() {
            this.$nextTick(() => this.map.updateSize());
        },
        emitPrevious() {
            this.$emit('previous');
        },
        emitNext() {
            this.$emit('next');
        },
        reset() {
            this.setPaused();
            this.resetInteractionMode();
        },
        adaptKeyboardShortcuts() {
            if (this.enableJumpByFrame) {
                Keyboard.off('ArrowRight', this.emitNext, 0, this.listenerSet);
                Keyboard.off('ArrowLeft', this.emitPrevious, 0, this.listenerSet);
                this.keyboardOn('Shift+ArrowRight', this.emitNext, 0, this.listenerSet);
                this.keyboardOn('Shift+ArrowLeft', this.emitPrevious, 0, this.listenerSet);
                this.keyboardOn('ArrowRight', this.emitNextFrame, 0, this.listenerSet);
                this.keyboardOn('ArrowLeft', this.emitPreviousFrame, 0, this.listenerSet);
            } else {
                Keyboard.off('Shift+ArrowRight', this.emitNext, 0, this.listenerSet);
                Keyboard.off('Shift+ArrowLeft', this.emitPrevious, 0, this.listenerSet);
                Keyboard.off('ArrowRight', this.emitNextFrame, 0, this.listenerSet);
                Keyboard.off('ArrowLeft', this.emitPreviousFrame, 0, this.listenerSet);
                this.keyboardOn('ArrowRight', this.emitNext, 0, this.listenerSet);
                this.keyboardOn('ArrowLeft', this.emitPrevious, 0, this.listenerSet);
            }
        },
        handlePopout() {
            this.$emit('popout');
        },
        emitCancelAutoPlay() {
            this.$emit('cancel-auto-play');
        },
        keyboardOn() {
            this.keyboardOffCallbacks.push(Keyboard.on.apply(Keyboard, arguments));
        },
        getDraftColor() {
            return this.draftAnnotationUsesLabelColor ? this.selectedLabel?.color : null;
        },
        // Determine if the shape can currently be drawn, i.e. if LabelBOT doesn't block it
        // and the selected annotation guideline allows it for the selected label. This
        // can also be used by plugin tools.
        isShapeAllowed(shape) {
            if (this.isBlockedByLabelbot(shape)) {
                return false;
            }

            return !this.annotationGuideline
                || this.annotationGuideline.allowsShape(shape, this.selectedLabel?.id);
        },
        // Whole frame annotations are not available with LabelBOT.
        isBlockedByLabelbot(shape) {
            return shape === 'WholeFrame' && this.labelbotIsActive;
        },
        getShapeToolTitle(shape, title) {
            if (this.isBlockedByLabelbot(shape)) {
                return 'Whole frame annotations are not available while LabelBOT is enabled';
            }

            return this.isShapeAllowed(shape) ? title : 'This shape is not allowed by the annotation guideline';
        },
        maybeResetDisallowedTool() {
            if (this.interactionModeShape && !this.isShapeAllowed(this.interactionModeShape)) {
                this.resetInteractionMode();
            }
        },
        maybeSwitchToAutomaticTool() {
            // With an informational guideline, the tool is never reset but the label
            // may have a different preferred shape. Switching the tool would discard
            // the keyframes of a pending annotation.
            const hasPendingAnnotation = this.interactionModeShape
                && this.pendingAnnotation.frames?.length > 0;

            if (!this.hasSelectedLabel || hasPendingAnnotation) {
                return;
            }

            const shape = this.annotationGuideline?.getPreferredShape(this.selectedLabel.id);
            if (!this.canAdd || !shape || shape === this.interactionModeShape) {
                return;
            }

            // Activating the whole frame tool already starts a new annotation (or
            // creates one in single annotation mode).
            if (shape === 'WholeFrame') {
                return;
            }

            // Don't interrupt modes like attach or swap, which also depend on the
            // selected label.
            if (!this.isDefaultInteractionMode && !this.interactionModeShape) {
                return;
            }

            // The shape may not have a draw mode in the video annotation tool.
            const mode = 'draw' + shape;
            if (!INTERACTION_MODE_SHAPES.hasOwnProperty(mode)) {
                return;
            }

            this.interactionMode = mode;
        },
    },
    watch: {
        selectedAnnotations: {
            deep: true,
            handler(annotations) {
                // This allows selection of annotations outside OpenLayers and forwards
                // the state to the SelectInteraction.
                let source = this.annotationSource;
                let features = this.selectedFeatures;
                if (!source || !features) {
                    return;
                }

                let featureIdMap = {};
                let annotationIdMap = {};
                annotations.forEach(a => annotationIdMap[a.id] = true);
                let toRemove = [];

                features.forEach(f => {
                    const id = f.getId();
                    if (annotationIdMap[id]) {
                        featureIdMap[id] = true;
                    } else {
                        toRemove.push(f);
                    }
                });

                if (toRemove.length === features.getLength()) {
                    features.clear();
                } else {
                    toRemove.forEach(f => features.remove(f));
                }

                annotations
                    .filter(a => !featureIdMap[a.id])
                    .map(a => source.getFeatureById(a.id))
                    // Ignore a==null because the selected annotation may not exist in the
                    // current video frame.
                    .forEach(a => a && features.push(a));
            },
        },
        isDefaultInteractionMode(isDefault) {
            this.selectInteraction.setActive(isDefault);
        },
        annotationOpacity(opactiy) {
            if (this.annotationLayer) {
                this.annotationLayer.setOpacity(opactiy);
            }
        },
        heightOffset() {
            this.updateSize();
        },
        enableJumpByFrame() {
            this.adaptKeyboardShortcuts();
        },
        mapReadyRevision: {
            once: true,
            handler() {
                this.initLayersAndInteractions(this.map);
                this.initInitialCenterAndResolution(this.map);
            },
        },
        selectedLabel(newLabel) {
            if (!newLabel && !this.labelbotIsActive) {
                this.resetInteractionMode();
            }

            // The allowed shapes depend on the selected label and guideline.
            this.maybeResetDisallowedTool();
            this.maybeSwitchToAutomaticTool();
        },
        annotationGuideline() {
            this.maybeResetDisallowedTool();
            this.maybeSwitchToAutomaticTool();
        },
    },
    created() {
        // markRaw is essential here!
        this.map = markRaw(this.createMap());
        this.map.on('pointermove', this.updateMousePosition);
        this.map.on('moveend', this.emitMoveend);

        this.adaptKeyboardShortcuts();
        this.keyboardOn('Escape', this.resetInteractionMode, 0, this.listenerSet);
        this.keyboardOn('Control+ArrowRight', this.jumpForward, 0, this.listenerSet);
        this.keyboardOn('Control+ArrowLeft', this.jumpBackward, 0, this.listenerSet);
    },
    mounted() {
        this.map.setTarget(this.$el);
        this.$emit('initMap', this.map);
    },
    beforeUnmount() {
        // Release keyboard handlers when the component is destroyed (e.g. by opening
        // a video popout).
        this.keyboardOffCallbacks.forEach(off => off());
    }
};
</script>
