(()=>{"use strict";(globalThis.TURBOPACK||(globalThis.TURBOPACK=[])).push(["object"==typeof document?document.currentScript:void 0,16022,a=>{var b=a.i(90072),c=a.i(38671);let d={name:"OutputShader",uniforms:{tDiffuse:{value:null},toneMappingExposure:{value:1}},vertexShader:`
		precision highp float;

		uniform mat4 modelViewMatrix;
		uniform mat4 projectionMatrix;

		attribute vec3 position;
		attribute vec2 uv;

		varying vec2 vUv;

		void main() {

			vUv = uv;
			gl_Position = projectionMatrix * modelViewMatrix * vec4( position, 1.0 );

		}`,fragmentShader:`

		precision highp float;

		uniform sampler2D tDiffuse;

		#include <tonemapping_pars_fragment>
		#include <colorspace_pars_fragment>

		varying vec2 vUv;

		void main() {

			gl_FragColor = texture2D( tDiffuse, vUv );

			// tone mapping

			#ifdef LINEAR_TONE_MAPPING

				gl_FragColor.rgb = LinearToneMapping( gl_FragColor.rgb );

			#elif defined( REINHARD_TONE_MAPPING )

				gl_FragColor.rgb = ReinhardToneMapping( gl_FragColor.rgb );

			#elif defined( CINEON_TONE_MAPPING )

				gl_FragColor.rgb = CineonToneMapping( gl_FragColor.rgb );

			#elif defined( ACES_FILMIC_TONE_MAPPING )

				gl_FragColor.rgb = ACESFilmicToneMapping( gl_FragColor.rgb );

			#elif defined( AGX_TONE_MAPPING )

				gl_FragColor.rgb = AgXToneMapping( gl_FragColor.rgb );

			#elif defined( NEUTRAL_TONE_MAPPING )

				gl_FragColor.rgb = NeutralToneMapping( gl_FragColor.rgb );

			#elif defined( CUSTOM_TONE_MAPPING )

				gl_FragColor.rgb = CustomToneMapping( gl_FragColor.rgb );

			#endif

			// color space

			#ifdef SRGB_TRANSFER

				gl_FragColor = sRGBTransferOETF( gl_FragColor );

			#endif

		}`};class e extends c.u{constructor(){super(),this.isOutputPass=!0,this.uniforms=b.SP.clone(d.uniforms),this.material=new b.or({name:d.name,uniforms:this.uniforms,vertexShader:d.vertexShader,fragmentShader:d.fragmentShader}),this._fsQuad=new c.C(this.material),this._outputColorSpace=null,this._toneMapping=null}render(a,c,d){this.uniforms.tDiffuse.value=d.texture,this.uniforms.toneMappingExposure.value=a.toneMappingExposure,(this._outputColorSpace!==a.outputColorSpace||this._toneMapping!==a.toneMapping)&&(this._outputColorSpace=a.outputColorSpace,this._toneMapping=a.toneMapping,this.material.defines={},b.v0.getTransfer(this._outputColorSpace)===b.W7&&(this.material.defines.SRGB_TRANSFER=""),this._toneMapping===b.N9?this.material.defines.LINEAR_TONE_MAPPING="":this._toneMapping===b.Gr?this.material.defines.REINHARD_TONE_MAPPING="":this._toneMapping===b.d4?this.material.defines.CINEON_TONE_MAPPING="":this._toneMapping===b.c2?this.material.defines.ACES_FILMIC_TONE_MAPPING="":this._toneMapping===b.Li?this.material.defines.AGX_TONE_MAPPING="":this._toneMapping===b.x8?this.material.defines.NEUTRAL_TONE_MAPPING="":this._toneMapping===b.lG&&(this.material.defines.CUSTOM_TONE_MAPPING=""),this.material.needsUpdate=!0),!0===this.renderToScreen?a.setRenderTarget(null):(a.setRenderTarget(c),this.clear&&a.clear(a.autoClearColor,a.autoClearDepth,a.autoClearStencil)),this._fsQuad.render(a)}dispose(){this.material.dispose(),this._fsQuad.dispose()}}a.s(["OutputPass",0,e],16022)},38671,a=>{var b=a.i(90072);let c=new b.Sc(-1,1,1,-1,0,1);class d extends b.ld{constructor(){super(),this.setAttribute("position",new b.ki([-1,3,0,-1,-1,0,3,-1,0],3)),this.setAttribute("uv",new b.ki([0,2,0,0,2,0],2))}}let e=new d;a.s(["C",0,class{constructor(a){this._mesh=new b.kE(e,a)}dispose(){this._mesh.geometry.dispose()}render(a){a.render(this._mesh,c)}get material(){return this._mesh.material}set material(a){this._mesh.material=a}},"u",0,class{constructor(){this.isPass=!0,this.enabled=!0,this.needsSwap=!0,this.clear=!1,this.renderToScreen=!1}setSize(){}render(){console.error("THREE.Pass: .render() must be implemented in derived pass.")}dispose(){}}])}]);})()