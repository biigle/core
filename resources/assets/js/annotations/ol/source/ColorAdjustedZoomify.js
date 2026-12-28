import ImagesStore from '../../stores/images.js';
import TileState from '@biigle/ol/TileState';
import Zoomify, {CustomTile} from '@biigle/ol/source/Zoomify';
import {toSize} from '@biigle/ol/size';

/**
 * A Zoomify tile that draws its color adjusted version to a separate canvas. The
 * original tile is kept, so the color adjustment can be changed or reset.
 */
class ColorAdjustedTile extends CustomTile {
    getImage() {
        const image = super.getImage();

        if (this.getState() !== TileState.LOADED || ImagesStore.showOriginalTiles) {
            return image;
        }

        if (!ImagesStore.hasColorAdjustment) {
            this.adjustedCanvas = null;

            return image;
        }

        if (!this.adjustedCanvas) {
            this.adjustedCanvas = document.createElement('canvas');
            this.adjustedVersion = null;
        }

        if (this.adjustedVersion !== ImagesStore.colorAdjustmentVersion) {
            ImagesStore.drawColorAdjustedTile(image, this.adjustedCanvas);
            this.adjustedVersion = ImagesStore.colorAdjustmentVersion;
        }

        return this.adjustedCanvas;
    }
}

/**
 * Zoomify source that applies the color adjustment of the images store to its tiles.
 */
class ColorAdjustedZoomify extends Zoomify {
    constructor(options) {
        super(options);

        if (ImagesStore.supportsTileColorAdjustment(options)) {
            // The Zoomify source has no option to set the tile class.
            this.tileClass = ColorAdjustedTile.bind(null, toSize(this.tileGrid.getTileSize(0)));
        }
    }
}

export default ColorAdjustedZoomify;
