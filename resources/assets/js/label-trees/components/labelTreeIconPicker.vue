<template>
    <details
        ref="picker"
        class="label-tree-icon-picker"
        @toggle="handleToggle"
        @focusout="handleFocusout"
        @keydown="handleKeydown"
    >
        <summary class="label-tree-icon-picker__button btn btn-default" aria-label="Label tree icon">
            <i class="fa" :class="modelValue ? 'fa-' + modelValue : 'fa-icons'" aria-hidden="true"></i>
            <span>{{ modelValue ? modelValue.replace('-', ' ') : 'Choose icon' }}</span>
        </summary>
        <ul class="dropdown-menu label-tree-icon-picker__menu" role="listbox" aria-label="Available icons">
            <li v-for="icon in icons" :key="icon">
                <button
                    type="button"
                    class="label-tree-icon-picker__option"
                    role="option"
                    :aria-selected="modelValue === icon"
                    :aria-disabled="unavailableIcons.includes(icon)"
                    @click="selectIcon(icon)"
                >
                    <i class="fa" :class="'fa-' + icon" aria-hidden="true"></i>
                    {{ icon.replace('-', ' ') }}
                </button>
            </li>
            <li v-if="icons.length && unavailableIcons.length === icons.length" class="label-tree-icon-picker__notice">
                No unused icons remain for this name. Choose a different name for the label tree.
            </li>
            <li v-if="availabilityError" class="label-tree-icon-picker__notice">
                Could not check icon availability. Please try again.
            </li>
        </ul>
    </details>
</template>

<script>
/**
 * A selectable list of label tree icons.
 */
export default {
    emits: ['update:modelValue', 'toggle', 'type'],
    props: {
        modelValue: {
            type: String,
            default: null,
        },
        icons: {
            type: Array,
            required: true,
        },
        unavailableIcons: {
            type: Array,
            default: () => [],
        },
        availabilityError: {
            type: Boolean,
            default: false,
        },
    },
    methods: {
        handleToggle() {
            this.$emit('toggle', this.$refs.picker.open);
        },
        handleFocusout(event) {
            if (this.$refs.picker.contains(event.relatedTarget)) {
                return;
            }

            setTimeout(() => {
                if (!this.$refs.picker.contains(document.activeElement)) {
                    this.$refs.picker.open = false;
                }
            });
        },
        handleKeydown(event) {
            if (!this.$refs.picker.open || event.key.length !== 1 || event.ctrlKey || event.metaKey || event.altKey) {
                return;
            }

            event.preventDefault();
            this.$refs.picker.open = false;
            this.$emit('type', event.key);
        },
        selectIcon(icon) {
            if (this.unavailableIcons.includes(icon)) {
                return;
            }

            this.$emit('update:modelValue', icon);
            this.$refs.picker.open = false;
        },
    },
};
</script>