<template>
    <span>
        <strong>with<span v-if="rule.negate">out</span></strong>
        <strong v-if="restrictionText" v-text="restrictionText"></strong>
        <span v-text="name"></span>
        <strong v-if="dataName" v-text="dataName"></strong>
        <span class="text-muted" v-text="fileCount"></span>
    </span>
</template>

<script>
const RESTRICTION_OPERATORS = {
    lt: 'less than',
    eq: 'exactly',
    gt: 'more than',
};

/**
 * Base component for a filter list item
 *
 * @type {Object}
 */
export default {
    props: {
        rule: {
            type: Object,
            required: true,
        },
        type: {
            type: String,
            required: true,
        },
    },
    data() {
        return {
            name: this.rule.id,
        };
    },
    computed: {
        fileCount() {
            let typeForm = this.rule.sequence.length === 1 ? `${this.type}` : `${this.type}s`;
            return `(${this.rule.matchedFilesCount} ${typeForm})`;
        },
        restrictionText() {
            if (!this.rule.restriction) {
                return '';
            }

            let operator = RESTRICTION_OPERATORS[this.rule.restriction.operator];

            return `${operator} ${this.rule.restriction.count}`;
        },
        dataName() {
            if (this.rule.data) {
                if (this.rule.data.name) {
                    return this.rule.data.name;
                }
            }

            return '';
        },
    },
};
</script>
