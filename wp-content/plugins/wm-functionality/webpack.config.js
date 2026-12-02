const config = require( '@wordpress/scripts/config/webpack.config' );

module.exports = {
	...config,
	entry: async () => ( {
		...( await config.entry() ),
		'podcast-chapters/index': './src/podcast-chapters/index.js',
	} ),
};
