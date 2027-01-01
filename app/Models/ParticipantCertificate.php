<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ParticipantCertificate extends Model
{
    protected $hidden = ['generation_token'];
    protected $fillable=['training_certificate_setting_id','training_id','participant_id','sequence_number','certificate_number','generated_file_path','final_file_path','generated_at','uploaded_at','sent_at','sent_by','downloaded_at','uploaded_by','verification_token'];
    protected $casts=['generated_at'=>'datetime','uploaded_at'=>'datetime','sent_at'=>'datetime','downloaded_at'=>'datetime','generation_requires_signature'=>'boolean'];
    public function setting(){return $this->belongsTo(TrainingCertificateSetting::class,'training_certificate_setting_id');}
    public function training(){return $this->belongsTo(Training::class);}
    public function participant(){return $this->belongsTo(Participant::class);}
    public function electronicSignatureDocuments(){return $this->hasMany(ElectronicSignatureDocument::class)->where('status', '!=', 'superseded');}
    public function sender(){return $this->belongsTo(User::class,'sent_by');}
}
