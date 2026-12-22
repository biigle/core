<template>
<annotation-overlay
    v-slot="{startDrag}"
    class="labelbot-popup"
    :class="classObject"
    centered
    dragging-class="labelbot-popup--dragging"
    :connector-color="connectorColor"
    :feature="overlayFeature"
    :gap="overlayOffset"
    :line-source="lineSource"
    :map="map"
    :z-index="overlayZIndex"
    @dragstart="handleDragStart"
    @mouseenter="handleMouseEnter"
    @mouseleave="handleMouseLeave"
    @mousemove="handleMouseMove"
    >
    <div class="labelbot-popup-grab-area" @mousedown="startDrag">
        <i class="fas fa-grip-lines"></i>
    </div>
    <ul class="labelbot-labels">
        <li v-if="noLabels" class="labelbot-popup__message">
            <p>
                LabelBOT could not find similar annotations. Enter a label below, or close this popup to delete the annotation.
            </p>
        </li>
        <li v-else
            v-for="(label, index) in labels"
            class="labelbot-label"
            :class="getLabelClass(index)"
            :key="index"
            @click="selectLabel(index)"
            :title="getLabelTitle(label)"
            >
                <div
                    v-if="index === attachedIndex && hasProgressBar"
                    class="labelbot-label__progress-bar"
                    :style="progressBarStyle"
                    @animationend="confirmAndClose"
                    ></div>
                <div class="labelbot-label__name">
                    <span class="labelbot-label__color" :style="{ backgroundColor: '#'+label.color }"></span>
                    <span>{{ label.name }}</span>
                    <span class="labelbot-label__indicators">
                        <i
                            v-if="guideline && !guideline.isEnforced && guideline.hasLabel(label.id)"
                            class="fa fa-fw fa-clipboard-list"
                            title="This label is included in the annotation guideline"
                            ></i>
                        <span class="labelbot-label__keyboard">
                            <span class="fa fa-keyboard" aria-hidden="true"></span>
                            <span v-text="index + 1"></span>
                        </span>
                    </span>
                </div>
        </li>
        <li>
            <typeahead
                :items="choosableLabels"
                class="typeahead--block"
                more-info="tree.versionedName"
                placeholder="Find label"
                ref="popupTypeahead"
                title="Choose a different label"
                @focus="handleTypeaheadFocus"
                @select="selectTypeaheadLabel"
                ></typeahead>
        </li>
    </ul>
</annotation-overlay>
</template>

<script>
import AnnotationGuideline from '@/core/models/AnnotationGuideline.js';
import AnnotationOverlay from './annotationOverlay.vue';
import Events from '@/core/events';
import Keyboard from '@/core/keyboard';
import Typeahead from '@/label-trees/components/labelTypeahead.vue';
import {debounce} from '@/core/utils.js';
import {markRaw} from 'vue';

// Defined in CSS.
const OVERLAY_MAX_WIDTH = 300;
const OVERLAY_OFFSET = OVERLAY_MAX_WIDTH / 2 + 50;

// Defines the available settings options.
export const TIMEOUTS = [
    '3s',
    '5s',
    '10s',
    'off',
];

export default {
    emits: [
        'create-restored-labelbot-annotation',
        'update',
        'close',
        'delete',
        'focus',
        'grab',
        'release',
    ],
    components: {
        annotationOverlay: AnnotationOverlay,
        typeahead: Typeahead,
    },
    props: {
        focusedPopupKey: {
            type: [Number, String],
            required: true,
        },
        annotation: {
            type: Object,
            required: true,
        },
        feature: {
            type: Object,
            default: null,
        },
        lineSource: {
            type: Object,
            required: true,
        },
        map: {
            type: Object,
            required: true,
        },
        timeout: {
            type: Number,
            default: 1,
        },
        // The selected annotation guideline.
        guideline: {
            validator: AnnotationGuideline.validate,
            default: null,
        },
    },
    inject: ['labelTrees'],
    data() {
        return {
            shouldHaveProgressBar: true,
            maybeGetsAttention: false,
            typeaheadFocused: false,
            labelEventEmitted: false,
            annotationWithoutLabel: this.annotation.labelbotNoResults === true,
            // Annotations without LabelBOT results are not in the annotation source.
            overlayFeature: markRaw(this.feature ?? this.annotation.feature),
        };
    },
    computed: {
        localeCompareSupportsLocales() {
            try {
                'foo'.localeCompare('bar', 'i');
            } catch (e) {
                    return e.name === 'RangeError';
            }

            return false;
        },
        allLabels() {
            let labels = [];
            this.labelTrees.forEach(function (tree) {
                Array.prototype.push.apply(labels, tree.labels);
            });

            if (this.localeCompareSupportsLocales) {
                let collator = new Intl.Collator(undefined, {numeric: true, sensitivity: 'base'});
                labels.sort(function (a, b) {
                        return collator.compare(a.name, b.name);
                });
            } else {
                labels.sort(function (a, b) {
                        return a.name < b.name ? -1 : 1;
                });
            }

            return labels;
        },
        isFocused() {
            return this.popupKey === this.focusedPopupKey;
        },
        choosableLabels() {
            return this.allLabels.filter(this.canChoose);
        },
        labels() {
            return this.annotation.labelBOTLabels ?? [];
        },
        noLabels() {
            return this.annotation.labelbotNoResults === true;
        },
        attachedLabel() {
            return this.annotation.labels?.[0]?.label;
        },
        connectorColor() {
            // The "info" color.
            return this.noLabels ? '5bc0de' : this.attachedLabel?.color;
        },
        // The attached label is not necessarily the top 1 label of LabelBOT because the
        // backend chooses the first label that is allowed by the annotation guideline.
        attachedIndex() {
            return this.labels.findIndex(l => l.id === this.attachedLabel?.id);
        },
        classObject() {
            return {
                'labelbot-popup--focused': this.isFocused,
                'labelbot-popup--typing': this.typeaheadFocused,
            };
        },
        overlayOffset() {
            return OVERLAY_OFFSET;
        },
        overlayZIndex() {
            return this.isFocused ? 100 : null;
        },
        popupKey() {
            return this.annotation.id ?? this.annotation.feature.ol_uid;
        },
        hasProgressBar() {
            return this.isFocused && this.shouldHaveProgressBar;
        },
        timeoutValue() {
            return TIMEOUTS[this.timeout];
        },
        progressBarStyle() {
            return {
                'animation-duration': this.timeoutValue,
            };
        },
    },
    methods: {
        createAndClose(label) {
            this.annotationWithoutLabel = false;
            // We remove feature and labelbotNoResults because we don't need them anymore
            // when sending a create request to the controller.
            // Also this event bypass the save function in the mixin
            // eslint-disable-next-line no-unused-vars
            const {removeCallback, feature, labelbotNoResults, ...annotation} = this.annotation;
            annotation.label_id = label.id;
            this.$emit('create-restored-labelbot-annotation', { newAnnotation: annotation, removeCallback: removeCallback});
            this.emitClose();
        },
        canChoose(label) {
            if (!this.guideline) {
                return true;
            }

            return this.guideline.allowsLabel(label.id)
                && this.guideline.allowsAnnotationShape(this.annotation.shape, label.id);
        },
        getLabelClass(index) {
            return {
                'labelbot-label--attached': index === this.attachedIndex,
                'labelbot-label--progress': index === this.attachedIndex && this.hasProgressBar,
                'labelbot-label--disabled': !this.canChoose(this.labels[index]),
                'labelbot-label--muted': this.isOutsideOfGuideline(this.labels[index]),
            };
        },
        // Labels of informational guidelines can be chosen but labels outside of the
        // guideline are muted (like in the label trees).
        isOutsideOfGuideline(label) {
            return this.guideline?.labels.length > 0 && !this.guideline.hasLabel(label.id);
        },
        getLabelTitle(label) {
            if (this.guideline && !this.guideline.allowsLabel(label.id)) {
                return 'The label cannot be selected because it is not allowed by the annotation guideline';
            }

            if (!this.canChoose(label)) {
                return `The annotation guideline does not allow the shape ${this.annotation.shape} for the label ${label.name}`;
            }

            return `Choose label ${label.name}`;
        },
        updateAndClose(label) {
            // The attached label doesn't have to be updated.
            if (this.attachedLabel?.id !== label.id) {
                this.$emit('update', {label: label, annotation: this.annotation});
            }

            this.emitClose();
        },
        confirmAndClose() {
            this.emitClose();
            this.emitAttachedLabelEvent();
        },
        emitAttachedLabelEvent() {
            if (this.attachedIndex === -1) {
                Events.emit('labelbot.chose_label_other');
            } else {
                Events.emit(`labelbot.chose_label_${this.attachedIndex + 1}`);
            }
        },
        emitClose() {
            this.labelEventEmitted = true;
            this.$emit('close', this.annotation);
        },
        handleTypeaheadFocus() {
            this.typeaheadFocused = true;
            this.shouldHaveProgressBar = false;
        },
        handleMouseEnter() {
            this.maybeGetsAttention = true;

            if (!this.isFocused) {
                this.shouldHaveProgressBar = false;
            }

            this.$emit('focus', this.annotation);
        },
        handleMouseLeave() {
            this.maybeGetsAttention = false;
        },
        handleMouseMove() {
            debounce(() => {
                if (this.maybeGetsAttention) {
                    this.shouldHaveProgressBar = false;
                }
            }, 100, 'labelbot-popup-attention');
        },
        handleDragStart() {
            this.shouldHaveProgressBar = false;
        },
        handleEsc() {
            if (!this.isFocused) return;

            if (this.noLabels) {
                this.emitClose();
                return;
            }

            if (this.shouldHaveProgressBar) {
                this.shouldHaveProgressBar = false;
            } else {
                this.confirmAndClose();
            }
        },
        handleTypeaheadKey(e) {
            if (e.key === "Tab" || e.key === "Escape") {
                e.preventDefault();
                this.leaveTypeahead();
            }
        },
        enterTypeahead() {
            if (this.isFocused && !this.typeaheadFocused) {
                this.$refs.popupTypeahead?.$refs.input.focus();
                this.typeaheadFocused = true;
            }
        },
        leaveTypeahead() {
            if (this.isFocused && this.typeaheadFocused) {
                this.$refs.popupTypeahead?.$refs.input.blur();
                this.typeaheadFocused = false;
            }
        },
        deleteLabelAnnotation() {
            if (!this.isFocused) return;

            if (!this.noLabels) {
                this.$emit('delete', this.annotation);
            }
            // In case of no labels the annotation is deleted in beforeUnmount
            this.emitClose();
            Events.emit('labelbot.dismissed');
        },
        confirmAttachedLabel() {
            if (this.isFocused) {
                this.confirmAndClose();
            }
        },
        selectLabel1() {
            this.selectLabel(0);
        },
        selectLabel2() {
            this.selectLabel(1);
        },
        selectLabel3() {
            this.selectLabel(2);
        },
        selectTypeaheadLabel(label) {
            if (this.noLabels) {
                this.createAndClose(label);
            } else {
                this.updateAndClose(label);
            }
            Events.emit('labelbot.chose_label_other');
        },
        selectLabel(index) {
            const label = this.labels[index];
            if (!this.isFocused || !label || !this.canChoose(label)) {
                return;
            }

            if (index === this.attachedIndex) {
                this.confirmAndClose();
            } else {
                this.updateAndClose(label);
                Events.emit(`labelbot.chose_label_${index + 1}`);
            }
        },
    },
    watch: {
        feature(feature) {
            // The feature is removed if the video time changes to a frame without
            // the annotation. Keep the previous feature in this case.
            if (feature) {
                this.overlayFeature = markRaw(feature);
            }
        },
    },
    created() {
        if (this.timeout === (TIMEOUTS.length - 1)) {
            this.shouldHaveProgressBar = false;
        }

        Keyboard.on('Escape', this.handleEsc, 0, 'labelbot');
        Keyboard.on('Backspace', this.deleteLabelAnnotation, 0, 'labelbot');
        Keyboard.on('Tab', this.enterTypeahead, 0, 'labelbot');

        if (this.labels.length > 0) {
            Keyboard.on('Enter', this.confirmAttachedLabel, 0, 'labelbot');
            Keyboard.on('1', this.selectLabel1, 0, 'labelbot');
            Keyboard.on('2', this.selectLabel2, 0, 'labelbot');
            Keyboard.on('3', this.selectLabel3, 0, 'labelbot');
        }
    },
    mounted() {
        if (this.noLabels) {
            this.enterTypeahead();
        }

        this.$refs.popupTypeahead?.$refs.input?.addEventListener("keydown", this.handleTypeaheadKey);
    },
    beforeUnmount() {
        Keyboard.off('Escape', this.handleEsc, 'labelbot');
        Keyboard.off('Backspace', this.deleteLabelAnnotation, 'labelbot');
        Keyboard.off('Tab', this.enterTypeahead, 'labelbot');

        if (this.labels.length > 0) {
            Keyboard.off('Enter', this.confirmAttachedLabel, 'labelbot');
            Keyboard.off('1', this.selectLabel1, 'labelbot');
            Keyboard.off('2', this.selectLabel2, 'labelbot');
            Keyboard.off('3', this.selectLabel3, 'labelbot');

            // If the popup is closed and no event is sent,
            // then send the event of chose label_1
            // This also works if the image/video was changed while the popup was open
            // With an annotation guideline, the attached label is not necessarily
            // label 1.
            if (!this.labelEventEmitted) {
                this.emitAttachedLabelEvent();
            }
        }
        // We can't use a plain else here because the annotation may get a label via the typeahead.
        else if (this.annotationWithoutLabel) { 
            this.annotation.removeCallback();
        }
    },
};
</script>
