<template>
    <li class="list-group-item limit-text" @mouseenter="emitEnter">
        <h4 class="list-group-item-heading">
            <button v-if="editable" v-show="editing" type="button" class="btn btn-default btn-sm pull-right" title="Detach this label tree" @click="emitRemove"><i class="fa fa-trash"></i></button>
            <a :href="url"><i v-if="tree.icon_name" class="fa" :class="'fa-' + tree.icon_name" aria-hidden="true"></i> <span v-text="tree.name"></span></a>
        </h4>
        <p v-if="tree.description" class="list-group-item-text" v-text="tree.description"></p>
    </li>
</template>

<script>
export default {
    emits: [
        'enter',
        'remove'
    ],
    props: {
        tree: {
            type: Object,
            required: true,
        },
        baseUri: {
            type: String,
            required: true,
        },
        editable: {
            type: Boolean,
            required: true,
        },
        editing: {
            type: Boolean,
            default: false,
        },
    },
    computed: {
        url() {
            return this.baseUri + '/' + this.tree.id;
        },
    },
    methods: {
        emitRemove() {
            this.$emit('remove', this.tree);
        },
        emitEnter() {
            this.$emit('enter', this.tree);
        },
    },
};
</script>
